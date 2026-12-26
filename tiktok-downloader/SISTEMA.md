# TikDown — Documentación del sistema

## ¿Para qué sirve?

TikDown es un descargador de videos de TikTok sin marca de agua. El usuario pega el enlace de un video, lo previsualiza en el navegador y lo descarga en su dispositivo. No requiere registro ni cuenta.

---

## Stack tecnológico

| Capa | Tecnología | Versión |
|---|---|---|
| Backend | PHP | ^8.3 |
| Framework web | Laravel | ^13.17 |
| Base de datos | SQLite | (sesiones y caché) |
| Frontend CSS | Tailwind CSS | v4.3 |
| Bundler | Vite | v8 |
| HTTP cliente (backend) | `curl.exe` del sistema | — |
| Parser HTML | Symfony DomCrawler | ^7.4 |
| Servidor de desarrollo | `php artisan serve` + `npm run dev` | — |

### Por qué `curl.exe` en vez de Guzzle

Los proveedores de terceros que resuelven los videos (TikWM, tikvid) están protegidos por Cloudflare. Cloudflare detecta la huella TLS de Guzzle/PHP y devuelve 403. La huella TLS de `curl.exe` del sistema Windows pasa ese filtro. Por eso el backend usa `shell_exec` / `popen` con `curl.exe` para todas las peticiones a proveedores externos.

---

## Estructura de carpetas relevantes

```
tiktok-downloader/
├── app/
│   ├── Http/
│   │   └── Controllers/
│   │       └── TikTokController.php   # Controlador principal
│   └── Services/
│       └── TikTokDownloader.php       # Servicio de resolución de videos
├── resources/
│   ├── css/
│   │   └── app.css                    # Tailwind v4 + estilos personalizados
│   ├── js/
│   │   └── app.js                     # Entry point JS (vacío, lógica en Blade)
│   └── views/
│       ├── layouts/
│       │   └── app.blade.php          # Layout base compartido
│       └── tiktok/
│           ├── welcome.blade.php      # Página de bienvenida
│           └── downloader.blade.php   # Página de descarga
├── routes/
│   └── web.php                        # Definición de rutas
├── public/
│   └── build/                         # Assets compilados por Vite
└── vite.config.js                     # Configuración de Vite
```

---

## Rutas

| Método | URI | Nombre | Acción |
|---|---|---|---|
| GET | `/` | `welcome` | Página de bienvenida con instrucciones |
| GET | `/descargar` | `downloader` | Página del descargador |
| POST | `/fetch` | `tiktok.fetch` | Resuelve un enlace y devuelve datos del video en JSON |
| GET | `/stream` | `tiktok.stream` | Proxy para reproducir el video en el `<video>` del navegador |
| GET | `/download` | `tiktok.download` | Proxy que descarga el archivo y lo entrega al usuario |

---

## Componentes del backend

### `TikTokController`
**Archivo:** `app/Http/Controllers/TikTokController.php`

Controlador central con cinco métodos:

- **`welcome()`** — Retorna la vista `tiktok.welcome`.
- **`index()`** — Retorna la vista `tiktok.downloader`.
- **`fetch(Request)`** — Valida que la URL sea de TikTok, llama a `TikTokDownloader::resolve()` y devuelve el resultado como JSON. Devuelve 422 si el enlace no es válido o ningún proveedor pudo resolverlo.
- **`stream(Request)`** — Proxy inline: recibe una URL de CDN, verifica que el host esté en la lista de proveedores permitidos y transmite el contenido con `popen` + `curl.exe` para que el `<video>` del navegador lo reproduzca sin problemas de CORS o hotlink.
- **`download(Request)`** — Proxy de descarga: igual que `stream` pero fuerza la descarga como adjunto (`Content-Disposition: attachment`). Intenta obtener el `Content-Length` del servidor remoto para que la barra de progreso del frontend muestre el porcentaje exacto.

Métodos privados de apoyo:
- **`probeRemote(url)`** — Hace un HEAD con `curl.exe` para obtener el `Content-Length` sin descargar el archivo.
- **`pipeRemote(url)`** — Transmite el archivo remoto a la salida estándar en trozos usando `popen`, sin cargarlo en memoria.
- **`isAllowedHost(url)`** — Lista blanca de dominios permitidos como origen de descarga (tikwm.com, tiktokcdn.com, snapcdn.app, etc.).
- **`curlBinary()`** — Devuelve `curl.exe` en Windows y `curl` en Linux/Mac.

---

### `TikTokDownloader`
**Archivo:** `app/Services/TikTokDownloader.php`

Servicio que resuelve un enlace de TikTok en los metadatos del video y los URLs de descarga. Diseñado con múltiples proveedores en cadena: si el primero falla, intenta el siguiente.

**Método público:**
- **`resolve(string $url): array`** — Devuelve un array con:
  - `id`, `title`, `author`, `author_avatar`, `thumbnail`, `duration`
  - `video_url` — enlace SD (H.264, máxima compatibilidad)
  - `video_url_hd` — enlace HD (H.265/HEVC, requiere VLC en Windows)
  - `music_url` — enlace al audio MP3

**Proveedores (en orden de prioridad):**

1. **TikWM** (`https://www.tikwm.com/api/`) — API JSON. Rápida y completa: devuelve metadatos ricos (autor, avatar, duración, thumbnail). Falla si Cloudflare la bloquea en ese momento.
2. **tikvid.io** (`https://tikvid.io/api/ajaxSearch`) — Devuelve HTML dentro de un JSON. Se parsea con `Symfony\DomCrawler` buscando los botones `Download MP4`, `Download MP4 HD` y `Download MP3`. Metadatos más escasos (sin duración ni avatar).

**Por qué `shell_exec` en Windows:**
`proc_open` y `Symfony\Process` no heredan el DNS del Winsock cuando PHP corre como servidor de desarrollo (`php artisan serve`). `shell_exec` pasa por `cmd.exe` y sí hereda el contexto de red completo. En Linux/Mac se usa `proc_open` directamente.

---

## Componentes del frontend

### Layout base
**Archivo:** `resources/views/layouts/app.blade.php`

Plantilla compartida. Incluye:
- `<meta name="csrf-token">` para que el JS pueda enviar el token en las peticiones POST.
- `@vite(['resources/css/app.css', 'resources/js/app.js'])` para cargar los assets compilados.
- Header con logo SVG y enlace de navegación.
- Footer con aviso de uso personal.
- `@stack('scripts')` para que cada vista inyecte su JS al final del `<body>`.

---

### Vista de bienvenida
**Archivo:** `resources/views/tiktok/welcome.blade.php`

Contiene:
- **Hero** con título, descripción y botón CTA a `/descargar`.
- **Contador animado** — número que sube con easing hasta ~1.2M al entrar en pantalla (IntersectionObserver + requestAnimationFrame). Simula videos procesados.
- **Sección "Cómo funciona"** — tres pasos visuales con icono SVG centrado, número `01/02/03` y líneas de conexión punteadas entre ellos.
- **Cuadrícula decorativa de fondo** (`bg-grid`) — patrón de líneas muy tenue sobre el negro que da profundidad sin distraer.

---

### Vista de descarga
**Archivo:** `resources/views/tiktok/downloader.blade.php`

#### Estados visuales

| Estado | Qué se muestra |
|---|---|
| Inicial | Formulario de búsqueda con input y botón "Buscar" |
| Buscando | El formulario se oculta, aparece spinner grande con mensajes rotativos |
| Preview | El formulario se oculta, aparece la tarjeta del video con fade+slide |
| Error | Mensaje de error en rojo debajo del formulario |

#### Componentes del formulario

- **Botón pegar** (portapapeles) — llama a `navigator.clipboard.readText()` y rellena el input.
- **Validación visual en tiempo real** — mientras el usuario escribe, el borde cambia de color: verde si el dominio es `tiktok.com`, rojo si es otra URL, neutro si no es URL válida.
- **Chip inteligente** — cuando detecta un enlace de TikTok válido, aparece un chip con el ícono de TikTok y el `@usuario` extraído del enlace (`tiktok.com/@usuario/...`).

#### Tarjeta de preview

- **Fondo borroso** — el thumbnail del video se aplica como `background-image` en una capa con `blur-2xl` y opacidad baja, igual que hace Spotify con las portadas de álbum.
- **Reproductor `<video>`** — carga el video a través del proxy `/stream` para evitar bloqueos de CORS y hotlink del CDN.
- **Botón SD** — descarga en H.264, compatible con cualquier reproductor.
- **Botón HD** (solo aparece si el proveedor lo devolvió) — descarga en H.265/HEVC. Requiere VLC en Windows (el reproductor nativo no lo soporta sin extensión de pago).

#### Modal de progreso

- Abre cuando el usuario hace clic en Descargar.
- El JS descarga el archivo con `fetch()` leyendo el `ReadableStream` en trozos.
- Si el servidor devuelve `Content-Length`, muestra el porcentaje exacto; si no, muestra modo indeterminado con el tamaño recibido.
- **Barra shimmer** — animación CSS de brillo desplazándose mientras descarga (`progress-shimmer`).
- Al completarse: la barra cambia a verde, el spinner cambia a ícono de check, el modal se cierra solo a los 1.2 s y aparece un **toast** en la parte inferior que desaparece a los 3 s.

---

## CSS personalizado
**Archivo:** `resources/css/app.css`

Además del `@import 'tailwindcss'` estándar de v4, define:

| Clase / selector | Qué hace |
|---|---|
| `body::before` | Textura de ruido SVG inline con `opacity: 0.035`, da profundidad al fondo |
| `.bg-grid` | Cuadrícula de líneas finas (40×40 px) con `linear-gradient` |
| `.progress-shimmer` | Barra de progreso con gradiente rojo animado (keyframe `shimmer`) |
| `.counter-animate` | Fade-in + slide hacia arriba para el contador de la bienvenida |

---

## Flujo completo de una descarga

```
Usuario pega URL
        │
        ▼
POST /fetch  ──►  TikTokController::fetch()
                        │
                        ▼
               TikTokDownloader::resolve()
                        │
                  ┌─────┴──────┐
                  │            │
              TikWM API    tikvid.io
              (JSON)       (HTML+JSON)
                  │            │
                  └─────┬──────┘
                        │ primer proveedor que responde
                        ▼
               Devuelve { video_url, video_url_hd,
                          music_url, author, title,
                          thumbnail, duration, ... }
                        │
                        ▼
              JSON 200 al navegador
                        │
        ┌───────────────┴───────────────┐
        │                               │
  <video> carga                  Usuario hace clic
  GET /stream                    en Descargar
  (proxy inline)                 │
                                 ▼
                          GET /download
                          (proxy con popen)
                                 │
                          curl.exe → CDN
                                 │
                          stream al navegador
                                 │
                          Blob → <a download>
                                 │
                          Archivo en disco ✓
```

---

## Cómo correr el proyecto en local

```powershell
# 1. Instalar dependencias PHP
composer install

# 2. Configurar entorno
copy .env.example .env
php artisan key:generate
php artisan migrate

# 3. Instalar dependencias JS y compilar
npm install
npm run build

# 4. Levantar servidores (dos terminales separadas)
php artisan serve   # http://localhost:8000
npm run dev         # Vite HMR en :5173
```

> **Nota:** `npm run dev` debe estar corriendo para que los estilos de Tailwind se apliquen en desarrollo. Para producción solo se necesita `npm run build`.

---

## Limitaciones conocidas

| Limitación | Causa | Solución posible |
|---|---|---|
| Velocidad de búsqueda (~30-60 s) | `shell_exec` en Windows es más lento que una petición HTTP directa | Migrar a un hosting Linux donde `proc_open` funciona con DNS correcto |
| Dependencia de terceros | TikWM y tikvid no son APIs oficiales y pueden cambiar o caer | La arquitectura multi-proveedor permite agregar nuevos en `TikTokDownloader::providers()` sin tocar el resto |
| HD requiere VLC en Windows | Los videos HD de TikTok vienen en H.265/HEVC, que Windows no reproduce nativamente sin extensión | Se indica en la etiqueta del botón (`H.265 · VLC`) |
| Sin soporte para videos privados | Los proveedores de terceros no pueden acceder a videos privados | No tiene solución sin autenticación en TikTok |
