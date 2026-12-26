<!DOCTYPE html>
<html lang="es" class="h-full">

<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="csrf-token" content="{{ csrf_token() }}">
    <title>@yield('title', 'TikDown')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>

<body class="min-h-full bg-neutral-950 text-neutral-200 antialiased selection:bg-red-600 selection:text-white">
    <div class="flex min-h-screen flex-col">
        <header class="border-b border-neutral-900/80">
            <div class="mx-auto flex max-w-3xl items-center justify-between px-6 py-5">
                <a href="{{ route('welcome') }}" class="flex items-center gap-2.5 text-[15px] font-medium tracking-tight text-white">
                    {{-- Logo: trazo de nota TikTok con flecha de descarga embebida --}}
                    <svg xmlns="http://www.w3.org/2000/svg" fill="none" viewBox="0 0 24 24" stroke-width="1.5" stroke="currentColor" class="size-6">
                        <path stroke-linecap="round" stroke-linejoin="round" d="M3 16.5v2.25A2.25 2.25 0 0 0 5.25 21h13.5A2.25 2.25 0 0 0 21 18.75V16.5M16.5 12 12 16.5m0 0L7.5 12m4.5 4.5V3" />
                    </svg>

                    TikDown
                </a>

            </div>
        </header>

        <main class="flex flex-1 flex-col">
            @yield('content')
        </main>

        <footer class="border-t border-neutral-900/80">
            <div class="mx-auto max-w-3xl px-6 py-8 text-center text-xs text-neutral-500">&copy; Luis Villarreal
                solo para uso personal. Respeta los derechos de autor de los creadores.
            </div>
        </footer>
    </div>

    @stack('scripts')
</body>

</html>