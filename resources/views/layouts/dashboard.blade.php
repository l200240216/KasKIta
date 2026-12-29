@inject('navigationCash','App\Services\CashService')
@php
    $user = auth()->user();
    $isTreasure = $user->role === \App\Enums\Role::Bendahara;
    $roleLabel = $isTreasure ? 'Bendahara' : 'Anggota';
    // Label the entire separate database as simulation, even when new QRIS orders are disabled.
    $isSandboxKas = (\Illuminate\Support\Facades\DB::connection()->getDriverName() === 'mysql'
        && \Illuminate\Support\Facades\DB::connection()->getDatabaseName() === 'kaskita_qris_sandbox')
        || (app()->environment('testing') && config('qris.enabled') === true);
    // Only treasurer sees group-wide unpaid counts. Reuse dashboard snapshot if supplied.
    $navUnpaidCount = $isTreasure ? ($unpaidCount ?? $navigationCash->unpaidCount()) : 0;
    $initials = collect(preg_split('/\s+/u', trim($user->name)))->take(2)
        ->map(fn ($part) => mb_strtoupper(mb_substr($part, 0, 1)))->implode('');
    $items = $isTreasure ? [
        ['bendahara.dashboard', 'dashboard', 'Dashboard', 'Beranda'],
        ['bendahara.anggota.index', 'users', 'Data Anggota', 'Anggota'],
        ['bendahara.tagihan.index', 'bill', 'Tagihan Iuran', 'Tagihan'],
        ['bendahara.pembayaran.index', 'payment', 'Pembayaran', 'Bayar'],
        ['bendahara.pengeluaran.index', 'expense', 'Pengeluaran', 'Pengeluaran'],
        ['bendahara.laporan.index', 'report', 'Laporan Keuangan', 'Laporan'],
    ] : [
        ['anggota.dashboard', 'dashboard', 'Dashboard', 'Beranda'],
        ['anggota.iuran.index', 'bill', 'Iuran Saya', 'Iuran'],
        ['anggota.riwayat.index', 'history', 'Riwayat Pembayaran', 'Riwayat'],
        ['anggota.pengeluaran.index', 'expense', 'Pengeluaran Kas', 'Pengeluaran'],
    ];
    $mobileItems = array_slice($items, 0, 4);
    if ($isTreasure && (request()->routeIs('bendahara.dashboard') || request()->routeIs('bendahara.pengeluaran.*') || request()->routeIs('bendahara.laporan.*'))) {
        $mobileItems = [$items[0], $items[2], $items[3], $items[4]];
        if (\Illuminate\Support\Facades\Route::has('bendahara.laporan.index') && (request()->routeIs('bendahara.pengeluaran.*') || request()->routeIs('bendahara.laporan.*'))) {
            $mobileItems = [$items[0], $items[2], $items[4], $items[5]];
        }
    }
@endphp
<!doctype html>
<html lang="id">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <title>@yield('title', 'Dashboard') — KasKita</title>
    @vite(['resources/css/app.css', 'resources/js/app.js'])
</head>
<body class="kas-app-shell min-h-screen bg-kas-background text-slate-900 antialiased">
    <a href="#main-content" class="kas-skip-link">Lewati ke konten</a>
    <aside class="fixed inset-y-0 left-0 z-30 hidden w-60 flex-col border-r border-kas-border bg-white lg:flex">
        <div class="flex h-16 items-center border-b border-kas-border px-5"><x-ui.brand /></div>
        <nav class="flex min-h-0 flex-1 flex-col gap-1 overflow-y-auto px-3 py-4" aria-label="Navigasi utama"><x-ui.dashboard-nav :items="$items" :unpaid-count="$navUnpaidCount"/></nav>
        <form action="{{ route('logout') }}" method="POST" class="border-t border-kas-border p-3">@csrf
            <button type="submit" class="kas-nav-item w-full hover:bg-slate-50"><x-ui.icon name="logout" /> Keluar</button>
        </form>
    </aside>
    <div class="lg:pl-60">
        <header class="kas-app-header sticky top-0 z-20 border-b border-kas-border bg-white">
            <div class="kas-header-row flex min-h-16 items-center justify-between gap-3 px-4 md:px-6">
                <div class="flex min-w-0 items-center gap-3">
                    <button type="button" data-dashboard-toggle aria-controls="dashboard-mobile-menu" aria-label="Buka menu" aria-expanded="false" class="rounded-lg border border-kas-border p-2.5 lg:hidden"><x-ui.icon name="menu" /></button>
                    <div class="min-w-0">
                        <h1 class="truncate text-base font-semibold">@yield('title', 'Dashboard')</h1>
                        <p class="truncate text-xs text-slate-600"><span class="lg:hidden">
                            @hasSection('mobile-subtitle')
                                @yield('mobile-subtitle')
                            @else
                                {{ $user->name }} • {{ $isTreasure ? 'Bendahara' : 'Hanya Baca' }}
                            @endif
                        </span><span class="hidden lg:inline">@yield('subtitle')</span></p>
                    </div>
                </div>
                @hasSection('header-actions')
                    <div class="shrink-0 lg:hidden">@yield('header-actions')</div>
                @endif
                <div @class(['shrink-0 items-center gap-2', 'hidden lg:flex' => $__env->hasSection('header-actions'), 'flex' => !$__env->hasSection('header-actions')])>
                    <div class="grid size-9 place-items-center rounded-full bg-kas-primary-container text-xs font-bold text-kas-primary">{{ $initials }}</div>
                    <div class="hidden text-xs lg:block"><p class="font-semibold">{{ $user->name }}</p><p class="text-slate-600">{{ $roleLabel }}</p></div>
                </div>
            </div>
            <div id="dashboard-mobile-menu" data-dashboard-menu class="kas-nav-menu hidden border-t border-kas-border bg-white p-3 lg:hidden">
                <nav aria-label="Menu lengkap" class="space-y-1"><x-ui.dashboard-nav :items="$items" :unpaid-count="$navUnpaidCount" /></nav>
                <form action="{{ route('logout') }}" method="POST" class="mt-2 border-t border-kas-border pt-2">@csrf
                    <button type="submit" class="kas-nav-item w-full"><x-ui.icon name="logout" /> Keluar</button>
                </form>
            </div>
        </header>
        <main id="main-content" tabindex="-1" class="kas-main mx-auto max-w-[1600px] px-4 pb-24 pt-5 md:px-6 lg:pb-8">
            @if($isSandboxKas)
                <div role="note" class="mb-4 flex items-start gap-2 rounded-lg border border-amber-200 bg-amber-50 px-3 py-2 text-xs leading-relaxed text-amber-900">
                    <x-ui.icon name="alert" class="mt-0.5"/>
                    <div><strong>KasKita Sandbox</strong> — seluruh saldo, tagihan, dan pembayaran di lingkungan ini merupakan data simulasi, bukan kas riil.</div>
                </div>
            @endif
            @yield('content')
        </main>
    </div>
    <nav class="fixed inset-x-0 bottom-0 z-20 flex border-t border-kas-border bg-white pb-[env(safe-area-inset-bottom)] lg:hidden" aria-label="Navigasi bawah">
        <x-ui.dashboard-nav :items="$mobileItems" :mobile="true" :unpaid-count="$navUnpaidCount" />
    </nav>
</body>
</html>
