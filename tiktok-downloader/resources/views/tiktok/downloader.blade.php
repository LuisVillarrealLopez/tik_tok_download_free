@extends('layouts.app')

@section('title', 'Descargar video · TikDown')

@section('content')

{{-- A/D Cuadrícula decorativa de fondo --}}
<div class="pointer-events-none fixed inset-0 z-0 bg-grid"></div>

<section class="section-glow relative z-10 mx-auto flex w-full max-w-lg flex-1 flex-col justify-center px-6 py-16"
         id="downloader-root"
         data-fetch-route="{{ route('tiktok.fetch') }}"
         data-stream-route="{{ route('tiktok.stream') }}"
         data-download-route="{{ route('tiktok.download') }}">

    <div class="mb-10 text-center">
        <h1 class="text-2xl font-semibold tracking-tight text-white">Descargar video</h1>
        <p class="mt-2 text-sm text-neutral-500">Pega el enlace de cualquier video de TikTok.</p>
    </div>

    {{-- ① Vista previa con F: fondo borroso del thumbnail --}}
    <div id="preview"
         class="mb-8 opacity-0 translate-y-2 transition-all duration-300 ease-out"
         style="display:none">

        {{-- F: contenedor con thumbnail como fondo borroso --}}
        <div class="card-gradient-border relative overflow-hidden rounded-2xl bg-neutral-950">
            {{-- Capa de fondo borroso --}}
            <div id="preview-bg"
                 class="absolute inset-0 scale-110 bg-cover bg-center opacity-25 blur-2xl"
                 style="background-image:none; z-index:0"></div>
            {{-- Capa oscura encima del blur para mantener legibilidad --}}
            <div class="absolute inset-0 bg-neutral-950/75" style="z-index:0"></div>

            {{-- Contenido por encima del fondo --}}
            <div class="relative flex flex-col gap-6 p-5 sm:flex-row" style="z-index:1">
                <div class="mx-auto w-full max-w-[190px] shrink-0">
                    <video id="preview-video" controls playsinline
                           class="aspect-[9/16] w-full rounded-xl bg-black object-contain ring-1 ring-white/10"></video>
                </div>

                <div class="flex flex-1 flex-col justify-between gap-3">
                    <div class="flex items-center gap-3">
                        {{-- El CDN de TikTok bloquea hotlinking por Referer.
                             referrerpolicy="no-referrer" lo evita en la mayoría de casos.
                             Si igual falla, onerror muestra un avatar con las iniciales. --}}
                        <div class="relative h-9 w-9 shrink-0">
                            <img id="preview-avatar" src="" alt=""
                                 referrerpolicy="no-referrer"
                                 class="h-9 w-9 rounded-full object-cover ring-1 ring-white/10"
                                 onerror="this.style.display='none'; document.getElementById('preview-avatar-fallback').style.display='flex';">
                            <span id="preview-avatar-fallback"
                                  class="absolute inset-0 hidden h-9 w-9 items-center justify-center rounded-full bg-neutral-800 ring-1 ring-white/10 text-xs font-semibold text-neutral-300 select-none"
                                  aria-hidden="true"></span>
                        </div>
                        <div class="min-w-0">
                            <p id="preview-author" class="truncate text-sm font-medium text-white"></p>
                            <p id="preview-duration" class="text-xs text-neutral-400"></p>
                        </div>
                    </div>
                    <p id="preview-title" class="line-clamp-3 text-sm leading-relaxed text-neutral-300"></p>

                    {{-- Botones con etiqueta de calidad --}}
                    <div class="flex flex-col gap-2 pt-1">
                        <div class="flex flex-wrap gap-2">
                            <button id="btn-download-sd" type="button"
                                    class="btn-primary group inline-flex items-center gap-2 rounded-full bg-red-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-red-500">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 3v13m0 0l-4-4m4 4l4-4" />
                                </svg>
                                Descargar
                                <span class="rounded bg-red-700/60 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-red-200 transition-colors group-hover:bg-red-600/60">SD · H.264</span>
                            </button>

                            <button id="btn-download-hd" type="button"
                                    class="btn-secondary group hidden inline-flex items-center gap-2 rounded-full border border-white/10 px-5 py-2.5 text-sm font-medium text-neutral-300 hover:border-white/20 hover:text-white">
                                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                                    <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 3v13m0 0l-4-4m4 4l4-4" />
                                </svg>
                                HD
                                <span class="rounded bg-white/5 px-1.5 py-0.5 text-[10px] font-semibold tracking-wide text-neutral-400 transition-colors group-hover:bg-white/10">H.265 · VLC</span>
                            </button>
                        </div>

                        <button id="btn-cancel" type="button"
                                class="self-start text-xs text-neutral-600 transition-colors hover:text-neutral-300">
                            Buscar otro video
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

    {{-- Estado de búsqueda en curso --}}
    <div id="searching-state" style="display:none"
         class="mb-8 flex flex-col items-center gap-4 py-8 opacity-0 transition-opacity duration-200"
         role="status" aria-live="polite" aria-atomic="true">
        <div class="flex items-center gap-3 text-neutral-400">
            <svg class="h-5 w-5 animate-spin text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
            </svg>
            <span id="searching-msg" class="text-sm">Analizando el enlace...</span>
        </div>
        <p class="text-xs text-neutral-600">Esto puede tomar unos segundos</p>
    </div>

    {{-- Formulario de búsqueda --}}
    <form id="search-form">
        <label for="url-input" class="sr-only">Enlace del video</label>

        {{-- E: chip de usuario TikTok (aparece cuando el dominio es válido) --}}
        <div id="tiktok-chip"
             class="mb-2 hidden items-center gap-1.5 pl-1">
            <span class="inline-flex items-center gap-1.5 rounded-full border border-emerald-800/50 bg-emerald-950/60 px-2.5 py-1 text-xs font-medium text-emerald-400">
                <svg class="h-3 w-3" fill="currentColor" viewBox="0 0 24 24">
                    <path d="M19.59 6.69a4.83 4.83 0 01-3.77-4.25V2h-3.45v13.67a2.89 2.89 0 01-2.88 2.5 2.89 2.89 0 01-2.89-2.89 2.89 2.89 0 012.89-2.89c.28 0 .54.04.79.1V9.01a6.33 6.33 0 00-.79-.05 6.34 6.34 0 00-6.34 6.34 6.34 6.34 0 006.34 6.34 6.34 6.34 0 006.33-6.34V8.69a8.18 8.18 0 004.84 1.56V6.79a4.86 4.86 0 01-1.07-.1z"/>
                </svg>
                <span id="chip-username">TikTok</span>
            </span>
        </div>

        <div id="input-wrapper"
             class="flex items-center gap-2 rounded-full border border-neutral-800 bg-neutral-900/40 py-1.5 pl-5 pr-1.5 transition-colors duration-300 focus-within:border-neutral-600">

            {{-- Botón pegar del portapapeles --}}
            <button id="btn-paste" type="button" title="Pegar enlace"
                    class="shrink-0 text-neutral-600 transition-colors hover:text-neutral-300"
                    aria-label="Pegar del portapapeles">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M9 5H7a2 2 0 00-2 2v12a2 2 0 002 2h10a2 2 0 002-2V7a2 2 0 00-2-2h-2M9 5a2 2 0 002 2h2a2 2 0 002-2M9 5a2 2 0 012-2h2a2 2 0 012 2" />
                </svg>
            </button>

            <input id="url-input" type="url" name="url" inputmode="url"
                   autocomplete="off" spellcheck="false" required
                   placeholder="https://www.tiktok.com/@usuario/video/..."
                   class="min-w-0 flex-1 bg-transparent py-2 text-sm text-white placeholder-neutral-600 outline-none">

            {{-- Ícono de validación: check verde / x roja --}}
            <span id="input-icon-valid"
                  class="pointer-events-none shrink-0 opacity-0 transition-opacity duration-300"
                  aria-hidden="true">
                <svg class="h-4 w-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
                </svg>
            </span>
            <span id="input-icon-invalid"
                  class="pointer-events-none shrink-0 opacity-0 transition-opacity duration-300"
                  aria-hidden="true">
                <svg class="h-4 w-4 text-red-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2.5">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M6 18L18 6M6 6l12 12" />
                </svg>
            </span>

            <button id="btn-search" type="submit"
                    class="btn-primary inline-flex shrink-0 items-center gap-2 rounded-full bg-red-600 px-5 py-2.5 text-sm font-medium text-white hover:bg-red-500 disabled:cursor-not-allowed disabled:opacity-60">
                <span id="search-label">Buscar</span>
            </button>
        </div>

        <p id="url-hint" class="mt-2 hidden pl-5 text-xs text-neutral-600"></p>
    </form>

    {{-- Error --}}
    <div id="error-box" class="mt-4 hidden items-start gap-2 text-sm text-red-400">
        <svg xmlns="http://www.w3.org/2000/svg" class="mt-0.5 h-4 w-4 shrink-0" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M12 9v4m0 4h.01M10.29 3.86L1.82 18a2 2 0 001.71 3h16.94a2 2 0 001.71-3L13.71 3.86a2 2 0 00-3.42 0z" />
        </svg>
        <span id="error-text"></span>
    </div>
</section>

{{-- G: Modal de progreso con shimmer --}}
<div id="progress-modal"
     class="fixed inset-0 z-50 hidden items-center justify-center bg-neutral-950/85 p-4 backdrop-blur-sm">
    <div class="w-full max-w-sm rounded-2xl border border-neutral-800 bg-neutral-900 p-7">
        <div class="flex items-center gap-3">
            <svg id="modal-icon-loading" class="h-5 w-5 animate-spin text-red-500" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" aria-hidden="true">
                <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 0 1 8-8v4a4 4 0 0 0-4 4H4z"></path>
            </svg>
            <svg id="modal-icon-done" class="hidden h-5 w-5 text-emerald-400" xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2" aria-hidden="true">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
            </svg>
            <h3 id="progress-title" class="text-[15px] font-medium text-white"
                role="status" aria-live="polite" aria-atomic="true">Descargando video</h3>
        </div>

        <div class="mt-6">
            {{-- G: track de la barra --}}
            <div class="h-1.5 w-full overflow-hidden rounded-full bg-neutral-800">
                {{-- La clase progress-shimmer se aplica desde JS mientras descarga --}}
                <div id="progress-bar"
                     class="h-full w-0 rounded-full bg-red-600 transition-[width] duration-150"></div>
            </div>
            <div class="mt-3 flex justify-between text-xs tabular-nums text-neutral-500">
                <span id="progress-percent">0%</span>
                <span id="progress-size"></span>
            </div>
        </div>

        <button id="progress-close" type="button"
                class="mt-7 hidden w-full rounded-full border border-neutral-700 px-4 py-2.5 text-sm font-medium text-neutral-300 transition-colors hover:border-neutral-500 hover:text-white">
            Cerrar
        </button>

        {{-- Botón cancelar: visible durante la descarga, se oculta al completar --}}
        <button id="progress-cancel" type="button"
                class="mt-3 w-full rounded-full px-4 py-2 text-xs text-neutral-600 transition-colors hover:text-neutral-400">
            Cancelar descarga
        </button>
    </div>
</div>

{{-- Toast de descarga completada --}}
<div id="toast"
     class="pointer-events-none fixed bottom-6 left-1/2 z-50 -translate-x-1/2 translate-y-4 opacity-0 transition-all duration-300 ease-out"
     role="status" aria-live="polite" aria-atomic="true">
    <div class="flex items-center gap-2.5 rounded-full border border-neutral-800 bg-neutral-900 px-5 py-3 text-sm font-medium text-white shadow-xl shadow-black/40">
        <svg class="h-4 w-4 text-emerald-400" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
            <path stroke-linecap="round" stroke-linejoin="round" d="M5 13l4 4L19 7" />
        </svg>
        Video descargado
    </div>
</div>
@endsection

