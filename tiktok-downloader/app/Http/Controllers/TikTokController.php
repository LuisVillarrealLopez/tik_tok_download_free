<?php

namespace App\Http\Controllers;

use App\Services\TikTokDownloader;
use Illuminate\Http\Request;
use RuntimeException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class TikTokController extends Controller
{
    /**
     * User-Agent usado al descargar los archivos desde los CDN.
     */
    private const DL_USER_AGENT = 'Mozilla/5.0 (Windows NT 10.0; Win64; x64) AppleWebKit/537.36 (KHTML, like Gecko) Chrome/122.0 Safari/537.36';

    public function __construct(private readonly TikTokDownloader $downloader)
    {
    }

    /**
     * Muestra la página de bienvenida con las instrucciones.
     */
    public function welcome()
    {
        return view('tiktok.welcome');
    }

    /**
     * Muestra la página del descargador con el formulario.
     */
    public function index()
    {
        return view('tiktok.downloader');
    }

    /**
     * Resuelve un enlace de TikTok y devuelve los datos del video en JSON.
     */
    public function fetch(Request $request)
    {
        $validated = $request->validate([
            'url' => ['required', 'string', 'url', 'max:2048'],
        ], [
            'url.required' => 'Pega el enlace del video de TikTok.',
            'url.url' => 'El enlace no tiene un formato válido.',
        ]);

        if (! $this->looksLikeTikTok($validated['url'])) {
            return response()->json([
                'message' => 'El enlace no parece ser de TikTok.',
            ], 422);
        }

        try {
            $video = $this->downloader->resolve($validated['url']);
        } catch (RuntimeException $e) {
            return response()->json([
                'message' => $e->getMessage(),
            ], 422);
        }

        return response()->json([
            'data' => $video,
        ]);
    }

    /**
     * Descarga el archivo remoto y lo entrega al usuario como adjunto,
     * evitando problemas de CORS y forzando la descarga.
     */
    public function download(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'url', 'max:2048'],
            'name' => ['nullable', 'string', 'max:100'],
            'type' => ['nullable', 'in:video,audio'],
        ]);

        $remoteUrl = $validated['file'];

        // Solo permitimos descargar desde dominios de proveedores de confianza.
        if (! $this->isAllowedHost($remoteUrl)) {
            abort(403, 'Origen de descarga no permitido.');
        }

        // El tipo lo indica el frontend; con respaldo por inspección de la URL.
        $isAudio = ($validated['type'] ?? null) === 'audio'
            || str_contains($remoteUrl, 'music')
            || str_contains($remoteUrl, '.mp3');
        $extension = $isAudio ? 'mp3' : 'mp4';
        $contentType = $isAudio ? 'audio/mpeg' : 'video/mp4';

        $filename = $this->sanitizeFilename($validated['name'] ?? 'tiktok') . '.' . $extension;

        [$contentLength] = $this->probeRemote($remoteUrl);

        $headers = [
            'Content-Type' => $contentType,
            'Content-Disposition' => 'attachment; filename="' . $filename . '"',
        ];

        if (! empty($contentLength)) {
            $headers['Content-Length'] = $contentLength;
        }

        return response()->stream(function () use ($remoteUrl) {
            $this->pipeRemote($remoteUrl);
        }, 200, $headers);
    }

    /**
     * Reproduce el archivo remoto en línea (para el reproductor de vista previa).
     * Es un proxy que evita problemas de CORS/hotlink de los CDN de terceros.
     */
    public function stream(Request $request): StreamedResponse
    {
        $validated = $request->validate([
            'file' => ['required', 'string', 'url', 'max:2048'],
        ]);

        $remoteUrl = $validated['file'];

        if (! $this->isAllowedHost($remoteUrl)) {
            abort(403, 'Origen no permitido.');
        }

        [$contentLength] = $this->probeRemote($remoteUrl);

        $headers = [
            'Content-Type' => 'video/mp4',
            'Content-Disposition' => 'inline',
        ];

        if (! empty($contentLength)) {
            $headers['Content-Length'] = $contentLength;
        }

        return response()->stream(function () use ($remoteUrl) {
            $this->pipeRemote($remoteUrl);
        }, 200, $headers);
    }

    /**
     * Obtiene el Content-Length del archivo remoto con curl via popen.
     */
    private function probeRemote(string $url): array
    {
        $curl = $this->curlBinary();
        $ua   = self::DL_USER_AGENT;

        $safeUrl = escapeshellarg($url);
        $safeUa  = escapeshellarg($ua);
        $suffix  = PHP_OS_FAMILY === 'Windows' ? ' 2>NUL' : ' 2>/dev/null';
        $cmdLine = "{$curl} -sSIL -A {$safeUa} -m 30 {$safeUrl}{$suffix}";

        $contentLength = null;
        $handle = popen($cmdLine, 'rb');

        if (is_resource($handle)) {
            $out = stream_get_contents($handle);
            pclose($handle);

            if (preg_match_all('/^content-length:\s*(\d+)/im', (string) $out, $m)) {
                $value = (int) end($m[1]);
                if ($value > 100 * 1024) {
                    $contentLength = (string) $value;
                }
            }
        }

        return [$contentLength];
    }

    /**
     * Vuelca el contenido del archivo remoto a la salida byte a byte.
     *
     * En Windows usa popen (que sí hereda el DNS y no tiene límite de buffer)
     * en lugar de shell_exec (que trunca archivos grandes) o proc_open
     * (que no hereda el DNS cuando PHP corre como servidor de desarrollo).
     */
    private function pipeRemote(string $url): void
    {
        $curl = $this->curlBinary();
        $ua   = self::DL_USER_AGENT;

        $safeUrl = escapeshellarg($url);
        $safeUa  = escapeshellarg($ua);
        $cmdLine = "{$curl} -sSL -A {$safeUa} -m 300 {$safeUrl}";

        if (PHP_OS_FAMILY === 'Windows') {
            $cmdLine .= ' 2>NUL';
        }

        $handle = popen($cmdLine, 'rb');

        if (! is_resource($handle)) {
            return;
        }

        while (! feof($handle)) {
            $chunk = fread($handle, 1024 * 256); // 256 KB por trozo
            if ($chunk === false || $chunk === '') {
                break;
            }
            echo $chunk;
            flush();
        }

        pclose($handle);
    }

    /**
     * Ruta al binario de curl según el sistema operativo.
     */
    private function curlBinary(): string
    {
        return PHP_OS_FAMILY === 'Windows' ? 'curl.exe' : 'curl';
    }

    /**
     * Comprueba si el host de una URL está en la lista de proveedores permitidos.
     */
    private function isAllowedHost(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST) ?: '';
        $allowedHosts = [
            'tikwm.com',
            'tiktokcdn.com',
            'tiktokcdn-us.com',
            'tokcdn.com',
            'tikvid.io',
            'snapcdn.app',
            'akamaized.net',
            'byteoversea.com',
        ];

        foreach ($allowedHosts as $allowedHost) {
            // Match exacto o subdominio legítimo (cdn.tikwm.com).
            // Se excluye la tercera condición str_ends_with($host, $allowedHost) porque
            // permitiría dominios como evil-tikwm.com (termina en tikwm.com sin el punto).
            if ($host === $allowedHost || str_ends_with($host, '.' . $allowedHost)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Comprueba de forma laxa si el host pertenece a TikTok.
     */
    private function looksLikeTikTok(string $url): bool
    {
        $host = parse_url($url, PHP_URL_HOST) ?: '';

        foreach (['tiktok.com', 'douyin.com'] as $domain) {
            if ($host === $domain || str_ends_with($host, '.' . $domain)) {
                return true;
            }
        }

        return false;
    }

    /**
     * Limpia un nombre de archivo para que sea seguro en el sistema de archivos.
     */
    private function sanitizeFilename(string $name): string
    {
        $name = preg_replace('/[^\pL\pN\-_ ]+/u', '', $name) ?? '';
        $name = trim($name);

        return $name !== '' ? mb_substr($name, 0, 80) : 'tiktok';
    }
}
