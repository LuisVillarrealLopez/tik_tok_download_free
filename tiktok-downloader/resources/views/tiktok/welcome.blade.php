@extends('layouts.app')

@section('title', 'TikDown · Descarga TikTok sin marca de agua')

@section('content')

{{-- A/D Cuadrícula decorativa de fondo --}}
<div class="pointer-events-none fixed inset-0 z-0 bg-grid opacity-100"></div>

<section class="section-glow relative z-10 mx-auto w-full max-w-3xl px-6">

    {{-- Hero --}}
    <div class="flex min-h-[64vh] flex-col items-center justify-center py-20 text-center">

        <p class="mb-5 text-xs font-medium uppercase tracking-[0.2em] text-neutral-500">
            Descargador de TikTok Sin Anuncios 
        </p>

        <h1 class="max-w-2xl text-4xl font-semibold leading-[1.1] tracking-tight text-white sm:text-6xl">
            Videos sin marca de agua,<br class="hidden sm:block"> limpios y al instante
        </h1>

        <p class="mt-6 max-w-md text-base leading-relaxed text-neutral-400">
            Pega el enlace, previsualiza el video y descárgalo. Sin registros, sin complicaciones.
        </p>

        <a href="{{ route('downloader') }}"
           class="btn-primary group mt-10 inline-flex items-center gap-2 rounded-full bg-red-600 px-7 py-3 text-sm font-medium text-white hover:bg-red-500">
            Descargar un video
            <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4 transition-transform group-hover:translate-x-0.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m0 0l-6-6m6 6l-6 6" />
            </svg>
        </a>

        {{-- B Contador de videos descargados --}}
        <div class="mt-12 flex items-center gap-2 text-neutral-600">
            <svg class="h-3.5 w-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                <path stroke-linecap="round" stroke-linejoin="round" d="M17 20h5v-2a3 3 0 00-5.356-1.857M17 20H7m10 0v-2c0-.656-.126-1.283-.356-1.857M7 20H2v-2a3 3 0 015.356-1.857M7 20v-2c0-.656.126-1.283.356-1.857m0 0a5.002 5.002 0 019.288 0" />
            </svg>
            <span class="text-xs">
                <span id="dl-counter" class="font-semibold tabular-nums text-neutral-400">0</span>
                <span class="ml-1">videos procesados</span>
            </span>
        </div>
    </div>

    <div class="border-t border-neutral-900/60"></div>

    {{-- C Pasos como flujo visual --}}
    <div class="py-20">
        <h2 class="text-center text-sm font-medium uppercase tracking-[0.2em] text-neutral-500">
            Cómo funciona
        </h2>

        <div class="mx-auto mt-14 grid max-w-2xl grid-cols-1 gap-0 sm:grid-cols-3">

            {{-- Paso 1 --}}
            <div class="group relative flex flex-col items-center text-center">
                {{-- Línea conectora derecha --}}
                <div class="absolute left-1/2 top-7 hidden h-px w-full border-t border-dashed border-neutral-800 sm:block"></div>

                <div class="relative z-10 flex h-14 w-14 items-center justify-center rounded-2xl border border-neutral-800 bg-neutral-950 transition-colors group-hover:border-neutral-700">
                    <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M13.828 10.172a4 4 0 010 5.656l-3 3a4 4 0 01-5.656-5.656l1.5-1.5M10.172 13.828a4 4 0 010-5.656l3-3a4 4 0 015.656 5.656l-1.5 1.5" />
                    </svg>
                </div>
                <div class="mt-5 px-4">
                    <p class="mb-1 text-xs font-semibold uppercase tracking-widest text-neutral-600">01</p>
                    <h3 class="text-[15px] font-medium text-white">Copia el enlace</h3>
                    <p class="mt-2 text-sm leading-relaxed text-neutral-500">
                        Abre el video en TikTok, toca Compartir y elige "Copiar enlace".
                    </p>
                </div>
            </div>

            {{-- Paso 2 --}}
            <div class="group relative flex flex-col items-center text-center">
                <div class="absolute left-1/2 top-7 hidden h-px w-full border-t border-dashed border-neutral-800 sm:block"></div>

                <div class="relative z-10 flex h-14 w-14 items-center justify-center rounded-2xl border border-neutral-800 bg-neutral-950 transition-colors group-hover:border-neutral-700">
                    <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M21 21l-4.35-4.35M11 18a7 7 0 100-14 7 7 0 000 14z" />
                    </svg>
                </div>
                <div class="mt-5 px-4">
                    <p class="mb-1 text-xs font-semibold uppercase tracking-widest text-neutral-600">02</p>
                    <h3 class="text-[15px] font-medium text-white">Pega y busca</h3>
                    <p class="mt-2 text-sm leading-relaxed text-neutral-500">
                        Pega el enlace en TikDown y presiona buscar para ver la vista previa.
                    </p>
                </div>
            </div>

            {{-- Paso 3 --}}
            <div class="group relative flex flex-col items-center text-center">
                <div class="relative z-10 flex h-14 w-14 items-center justify-center rounded-2xl border border-neutral-800 bg-neutral-950 transition-colors group-hover:border-neutral-700">
                    <svg class="h-6 w-6 text-red-600" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="1.75">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M4 16v1a3 3 0 003 3h10a3 3 0 003-3v-1M12 3v13m0 0l-4-4m4 4l4-4" />
                    </svg>
                </div>
                <div class="mt-5 px-4">
                    <p class="mb-1 text-xs font-semibold uppercase tracking-widest text-neutral-600">03</p>
                    <h3 class="text-[15px] font-medium text-white">Descarga</h3>
                    <p class="mt-2 text-sm leading-relaxed text-neutral-500">
                        Reproduce el video para confirmar y descárgalo con seguimiento del progreso.
                    </p>
                </div>
            </div>

        </div>

        <div class="mt-14 text-center">
            <a href="{{ route('downloader') }}"
               class="inline-flex items-center gap-2 text-sm text-neutral-500 transition-colors hover:text-white">
                Comenzar ahora
                <svg class="h-4 w-4" fill="none" viewBox="0 0 24 24" stroke="currentColor" stroke-width="2">
                    <path stroke-linecap="round" stroke-linejoin="round" d="M5 12h14m0 0l-6-6m6 6l-6 6" />
                </svg>
            </a>
        </div>
    </div>

</section>
@endsection

