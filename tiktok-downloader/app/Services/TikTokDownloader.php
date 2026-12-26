<?php

namespace App\Services;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\DomCrawler\Crawler;
use Throwable;

/**
 * Servicio que resuelve un enlace de TikTok a su video sin marca de agua.
 *
 * TikTok no ofrece una API oficial para esto, así que dependemos de servicios
 * de terceros. Estos proveedores (TikWM, tikvid) están protegidos por
 * Cloudflare, que bloquea las peticiones hechas con la librería HTTP de PHP
 * (Guzzle) por su huella TLS. Sin embargo, el binario `curl` del sistema sí
 * las atraviesa, así que usamos `curl` como cliente HTTP.
 *
 * El servicio intenta varios proveedores en orden y usa el primero que
 * responda correctamente. Para añadir o quitar proveedores, edita
 * $this->providers().
 */
class TikTokDownloader
{
    /**
     * User-Agent de navegador para reducir bloqueos.
     */
    private const USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    /**
     * TTL de la caché de resolución (en segundos).
     * Si dos usuarios piden el mismo video en este intervalo, no se vuelve
     * a golpear TikWM/tikvid.
     */
    private const CACHE_TTL = 7200; // 2 horas

    /**
     * Resuelve un enlace de TikTok probando cada proveedor en orden.
     *
     * El resultado se almacena en caché durante CACHE_TTL segundos para evitar
     * peticiones repetidas a los proveedores externos por el mismo video.
     *
     * @return array{
     *     id: string,
     *     title: string,
     *     author: string,
     *     author_avatar: ?string,
     *     thumbnail: ?string,
     *     duration: ?int,
     *     video_url: string,
     *     video_url_hd: ?string,
     *     music_url: ?string
     * }
     *
     * @throws RuntimeException cuando ningún proveedor pudo resolver el enlace.
     */
    public function resolve(string $url): array
    {
        $cacheKey = 'tiktok_video_' . md5($url);

        return Cache::remember($cacheKey, self::CACHE_TTL, function () use ($url) {
            $errors = [];

            foreach ($this->providers() as $name => $provider) {
                try {
                    $result = $provider($url);

                    if (! empty($result['video_url'])) {
                        Log::info('TikTokDownloader: proveedor exitoso', [
                            'provider' => $name,
                            'url'      => $url,
                            'video_id' => $result['id'] ?? '',
                        ]);

                        return $result;
                    }

                    $errors[] = ['provider' => $name, 'reason' => 'sin enlace de video'];
                    Log::warning('TikTokDownloader: proveedor sin enlace', [
                        'provider' => $name,
                        'url'      => $url,
                    ]);
                } catch (Throwable $e) {
                    $errors[] = ['provider' => $name, 'reason' => $e->getMessage()];
                    Log::warning('TikTokDownloader: proveedor falló', [
                        'provider' => $name,
                        'url'      => $url,
                        'error'    => $e->getMessage(),
                    ]);
                }
            }

            // Todos los proveedores fallaron.
            Log::error('TikTokDownloader: todos los proveedores fallaron', [
                'url'    => $url,
                'errors' => $errors,
            ]);

            throw new RuntimeException(
                'No se pudo resolver el video con ningún proveedor. ' .
                'Puede que el enlace sea privado o que los servicios estén temporalmente caídos.'
            );
        });
    }

    /**
     * Lista ordenada de proveedores. El primero que funcione gana.
     *
     * @return array<string, callable(string): array>
     */
    private function providers(): array
    {
        return [
            'tikwm' => fn (string $url) => $this->viaTikwm($url),
            'tikvid' => fn (string $url) => $this->viaTikvid($url),
        ];
    }

    /**
     * Proveedor 1: TikWM (JSON). Rápido y completo.
     */
    private function viaTikwm(string $url): array
    {
        $raw = $this->httpPost('https://www.tikwm.com/api/', [
            'url' => $url,
            'hd' => '1',
        ], [
            'Referer: https://www.tikwm.com/',
            'Accept: application/json, text/plain, */*',
            'X-Requested-With: XMLHttpRequest',
        ]);

        $body = json_decode($raw, true);

        if (! is_array($body) || ($body['code'] ?? -1) !== 0 || empty($body['data'])) {
            $code = $body['code'] ?? 'unknown';
            $msg  = $body['msg'] ?? 'respuesta inválida';
            Log::warning('TikTokDownloader[tikwm]: respuesta de API inválida', [
                'code'  => $code,
                'msg'   => $msg,
                'url'   => $url,
                'raw'   => mb_substr($raw, 0, 500),
            ]);
            throw new RuntimeException("tikwm API code={$code}: {$msg}");
        }

        $data = $body['data'];

        $videoUrl = $this->absoluteUrl($data['play'] ?? null, 'https://www.tikwm.com');

        if (empty($videoUrl)) {
            Log::warning('TikTokDownloader[tikwm]: sin enlace de reproducción', ['url' => $url]);
            throw new RuntimeException('sin enlace de reproducción');
        }

        return [
            'id' => (string) ($data['id'] ?? ''),
            'title' => $data['title'] ?? 'Video de TikTok',
            'author' => $data['author']['nickname'] ?? ($data['author']['unique_id'] ?? 'Desconocido'),
            'author_avatar' => $this->absoluteUrl($data['author']['avatar'] ?? null, 'https://www.tikwm.com'),
            'thumbnail' => $this->absoluteUrl($data['cover'] ?? ($data['origin_cover'] ?? null), 'https://www.tikwm.com'),
            'duration' => isset($data['duration']) ? (int) $data['duration'] : null,
            'video_url' => $videoUrl,
            'video_url_hd' => $this->absoluteUrl($data['hdplay'] ?? null, 'https://www.tikwm.com'),
            'music_url' => $this->absoluteUrl($data['music'] ?? null, 'https://www.tikwm.com'),
        ];
    }

    /**
     * Proveedor 2: tikvid.io (devuelve HTML dentro de un JSON). Se parsea el HTML.
     */
    private function viaTikvid(string $url): array
    {
        $raw = $this->httpPost('https://tikvid.io/api/ajaxSearch', [
            'q' => $url,
            'lang' => 'en',
            'vt' => 'home',
        ], [
            'Accept: */*',
            'Origin: https://tikvid.io',
            'Referer: https://tikvid.io/en',
            'X-Requested-With: XMLHttpRequest',
        ]);

        $body = json_decode($raw, true);

        if (! is_array($body) || ($body['status'] ?? '') !== 'ok' || empty($body['data'])) {
            $status = $body['status'] ?? 'unknown';
            $msg    = $body['msg'] ?? 'respuesta inválida';
            Log::warning('TikTokDownloader[tikvid]: respuesta de API inválida', [
                'status' => $status,
                'msg'    => $msg,
                'url'    => $url,
                'raw'    => mb_substr($raw, 0, 500),
            ]);
            throw new RuntimeException("tikvid status={$status}: {$msg}");
        }

        try {
            return $this->parseTikvidHtml($body['data']);
        } catch (Throwable $e) {
            Log::warning('TikTokDownloader[tikvid]: parse error del HTML', [
                'url'   => $url,
                'error' => $e->getMessage(),
                'html'  => mb_substr($body['data'], 0, 1000),
            ]);
            throw $e;
        }
    }

    /**
     * Ejecuta una petición POST usando el binario `curl` del sistema.
     *
     * Se usa `curl` en vez de Guzzle porque los proveedores están tras
     * Cloudflare, que bloquea la huella TLS de PHP pero deja pasar la de curl.
     *
     * @param  array<string, string>  $fields  Campos del formulario.
     * @param  list<string>  $headers  Cabeceras extra ("Nombre: valor").
     *
     * @throws RuntimeException si curl falla o devuelve un cuerpo vacío.
     */
    private function httpPost(string $url, array $fields, array $headers = []): string
    {
        $command = [
            $this->curlBinary(),
            '-s',            // silencioso
            '-S',            // pero muestra errores
            '--compressed',  // acepta gzip/deflate
            '-m', '30',      // timeout de 30 s
            '-A', self::USER_AGENT,
            '-X', 'POST',
        ];

        foreach ($headers as $header) {
            $command[] = '-H';
            $command[] = $header;
        }

        // --data-urlencode codifica de forma segura cada campo.
        foreach ($fields as $key => $value) {
            $command[] = '--data-urlencode';
            $command[] = "{$key}={$value}";
        }

        $command[] = $url;

        return $this->runCommand($command, 40);
    }

    /**
     * Ejecuta un comando y devuelve su stdout.
     *
     * En Windows usa shell_exec (cmd.exe) en vez de proc_open, porque
     * php artisan serve lanza PHP en un contexto donde proc_open no hereda
     * el DNS del sistema, pero shell_exec sí lo hace al pasar por cmd.exe.
     *
     * @param  list<string>  $args
     * @throws RuntimeException
     */
    private function runCommand(array $args, int $timeout = 60): string
    {
        if (PHP_OS_FAMILY === 'Windows') {
            // escapeshellarg() en Windows envuelve el argumento en comillas dobles
            // y escapa las comillas internas, protegiendo contra inyección en cmd.exe.
            $escaped = array_map('escapeshellarg', $args);

            $tmpErr = tempnam(sys_get_temp_dir(), 'curl_');
            $cmdLine = implode(' ', $escaped) . ' 2>"' . $tmpErr . '"';
            $output = shell_exec($cmdLine);
            $errContent = file_exists($tmpErr) ? trim((string) file_get_contents($tmpErr)) : '';
            @unlink($tmpErr);

            if ($output === null || trim($output) === '') {
                throw new RuntimeException(
                    $errContent !== '' ? 'curl falló: ' . $errContent : 'respuesta vacía del proveedor'
                );
            }

            return $output;
        }

        // Linux/Mac: proc_open hereda el entorno correctamente.
        $descriptors = [0 => ['pipe', 'r'], 1 => ['pipe', 'w'], 2 => ['pipe', 'w']];
        $proc = proc_open($args, $descriptors, $pipes, null, null);

        if (! is_resource($proc)) {
            throw new RuntimeException('No se pudo iniciar curl');
        }

        fclose($pipes[0]);
        stream_set_timeout($pipes[1], $timeout);
        $stdout = stream_get_contents($pipes[1]);
        $stderr = stream_get_contents($pipes[2]);
        fclose($pipes[1]);
        fclose($pipes[2]);
        $code = proc_close($proc);

        if ($code !== 0) {
            throw new RuntimeException('curl falló: ' . trim($stderr));
        }

        if (trim((string) $stdout) === '') {
            throw new RuntimeException('respuesta vacía del proveedor');
        }

        return (string) $stdout;
    }

    /**
     * Devuelve el binario de curl según el sistema operativo.
     */
    private function curlBinary(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl';
    }

    /**
     * Extrae los enlaces de descarga del HTML que devuelve tikvid.
     *
     * Los botones tienen textos como "Download MP4 [1]", "Download MP4 HD" y
     * "Download MP3". El texto puede traer iconos y &nbsp;, así que se normaliza.
     */
    private function parseTikvidHtml(string $html): array
    {
        $crawler = new Crawler($html);

        $videoUrl = null;
        $videoUrlHd = null;
        $musicUrl = null;

        $crawler->filter('a.tik-button-dl, a.button')->each(function (Crawler $node) use (&$videoUrl, &$videoUrlHd, &$musicUrl) {
            $href = $node->attr('href');

            // Ignora anclas de navegación (p. ej. "Download more videos" -> href="/").
            if (empty($href) || ! str_starts_with($href, 'http')) {
                return;
            }

            // Normaliza el texto: minúsculas, sin &nbsp;, espacios colapsados.
            $label = mb_strtolower($node->text(''));
            $label = str_replace("\xC2\xA0", ' ', $label);
            $label = trim(preg_replace('/\s+/', ' ', $label) ?? '');

            if (str_contains($label, 'mp3') || str_contains($label, 'audio')) {
                $musicUrl ??= $href;
            } elseif (str_contains($label, 'hd')) {
                // "download mp4 hd" -> HD (se evalúa antes que el mp4 genérico).
                $videoUrlHd ??= $href;
            } elseif (str_contains($label, 'mp4')) {
                $videoUrl ??= $href;
            }
        });

        // Respaldo: si no clasificó nada, toma cualquier enlace de descarga.
        if (empty($videoUrl) && empty($videoUrlHd)) {
            $crawler->filter('a')->each(function (Crawler $node) use (&$videoUrl) {
                $href = $node->attr('href');
                if (! empty($href) && str_starts_with($href, 'http') && $node->attr('href') !== '/') {
                    $videoUrl ??= $href;
                }
            });
        }

        // Si no se distinguió SD, usa el HD como enlace principal.
        $videoUrl ??= $videoUrlHd;

        if (empty($videoUrl)) {
            throw new RuntimeException('no se encontró enlace de descarga en la respuesta');
        }

        // Miniatura y título si vienen en el HTML.
        $thumbnail = null;
        if ($crawler->filter('img')->count() > 0) {
            $thumbnail = $crawler->filter('img')->first()->attr('src');
        }

        $title = 'Video de TikTok';
        if ($crawler->filter('h3')->count() > 0) {
            $title = trim($crawler->filter('h3')->first()->text($title)) ?: $title;
        }

        return [
            'id' => '',
            'title' => $title,
            'author' => 'TikTok',
            'author_avatar' => null,
            'thumbnail' => $thumbnail,
            'duration' => null,
            'video_url' => $videoUrl,
            'video_url_hd' => $videoUrlHd,
            'music_url' => $musicUrl,
        ];
    }

    /**
     * Convierte una ruta relativa en absoluta usando el host del proveedor.
     */
    private function absoluteUrl(?string $path, string $base): ?string
    {
        if (empty($path)) {
            return null;
        }

        if (str_starts_with($path, 'http://') || str_starts_with($path, 'https://')) {
            return $path;
        }

        return rtrim($base, '/') . '/' . ltrim($path, '/');
    }
}
