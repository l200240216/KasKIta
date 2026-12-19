<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'KasKita')</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="min-h-screen bg-white text-slate-900 antialiased">
<a href="#main-content" class="kas-skip-link">Lewati ke konten</a>
<header class="kas-public-header kas-app-header sticky top-0 z-20 border-b border-kas-border bg-white">
    <div class="mx-auto flex min-h-16 max-w-7xl items-center justify-between gap-3 px-5 md:px-8">
        <x-ui.brand />
        <nav class="hidden items-center gap-8 text-sm md:flex" aria-label="Navigasi publik">
            <a href="{{ url('/#fitur') }}" class="hover:text-kas-primary">Fitur Utama</a>
            <a href="{{ url('/#cara-kerja') }}" class="hover:text-kas-primary">Cara Kerja</a>
        </nav>
        <div class="flex items-center gap-2">
            @auth
                <x-ui.button :href="route('dashboard')">Dasbor</x-ui.button>
            @else
                <x-ui.button :href="route('login')"><span class="hidden md:inline">Masuk ke KasKita</span><span class="md:hidden">Masuk</span></x-ui.button>
            @endauth
            <button type="button" data-menu-toggle aria-controls="mobile-menu" aria-expanded="false" aria-label="Buka menu" class="rounded-lg border border-kas-border p-2.5 md:hidden">
                <svg class="size-4" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="2" aria-hidden="true"><path d="M4 6h16M4 12h16M4 18h16"/></svg>
            </button>
        </div>
    </div>
    <nav id="mobile-menu" data-mobile-menu class="kas-nav-menu hidden space-y-2 border-t border-kas-border px-5 py-3 text-sm md:hidden">
        <a class="block rounded-md px-2 py-3 hover:bg-kas-background" href="{{ url('/#fitur') }}">Fitur Utama</a>
        <a class="block rounded-md px-2 py-3 hover:bg-kas-background" href="{{ url('/#cara-kerja') }}">Cara Kerja</a>
    </nav>
</header>
@yield('content')
<footer class="border-t border-kas-border bg-white">
    <div class="mx-auto flex max-w-7xl flex-col gap-3 px-5 py-6 sm:flex-row sm:items-center sm:justify-between md:px-8">
        <x-ui.brand />
        <p class="text-xs text-kas-outline">© {{ now()->year }} KasKita. Platform Pengelolaan Kas Kelompok.</p>
    </div>
</footer>
</body>
</html>
