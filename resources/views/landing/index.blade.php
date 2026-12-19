@extends('layouts.guest')
@section('title', 'KasKita — Kelola kas kelompok')
@section('content')
<main id="main-content" tabindex="-1" class="kas-landing-main">
    <section class="mx-auto grid max-w-7xl gap-7 px-5 py-8 md:grid-cols-2 md:items-center md:px-8 md:py-16">
        <div>
            <h1 class="kas-landing-title max-w-xl font-bold tracking-tight">Kelola Kas Lebih Mudah, Transparan, dan Terorganisir</h1>
            <p class="mt-3 max-w-xl text-sm leading-relaxed text-slate-600 md:text-base">Catat iuran bulanan, pantau tunggakan anggota, simpan bukti nota pengeluaran, dan jaga keterbukaan kas kelompok dari satu tempat.</p>
            <div class="mt-6 flex flex-col gap-3 sm:flex-row">
                <x-ui.button :href="auth()->check() ? route('dashboard') : route('login')">{{ auth()->check() ? 'Buka Dasbor' : 'Masuk ke KasKita' }} <x-ui.icon name="arrow" /></x-ui.button>
                <x-ui.button href="#cara-kerja" variant="secondary">Pelajari Cara Kerja</x-ui.button>
            </div>
        </div>
        <div class="kas-preview min-w-0 overflow-hidden rounded-xl border border-kas-border bg-kas-background shadow-xs">
            <div class="flex items-center justify-between gap-2 border-b border-kas-border bg-white px-4 py-3">
                <div class="flex gap-1.5" aria-hidden="true"><span class="size-2 rounded-full bg-slate-200"></span><span class="size-2 rounded-full bg-slate-200"></span><span class="size-2 rounded-full bg-slate-200"></span></div>
                <span class="text-xs text-kas-outline">Pratinjau Dasbor (Ilustrasi)</span>
            </div>
            <div class="kas-preview-body p-4">
                <div class="grid grid-cols-2 gap-3">
                    <div class="rounded-lg border border-kas-border bg-white p-3"><p class="text-xs text-slate-600">Saldo Kas</p><p class="kas-preview-amount mt-1 font-bold tracking-tight">Rp 12.500.000</p></div>
                    <div class="rounded-lg border border-kas-border bg-white p-3"><p class="text-xs text-slate-600">Iuran Lunas</p><p class="kas-preview-amount mt-1 font-bold text-kas-primary">80% Lunas</p></div>
                </div>
                <div class="mt-4 overflow-hidden rounded-lg border border-kas-border bg-white">
                    <div class="flex items-center justify-between bg-kas-surface-container px-3 py-2 text-xs text-slate-600"><span>Simulasi Tagihan</span><span>Bulan Berjalan</span></div>
                    @foreach([['Anggota Contoh A','lunas','Lunas'],['Anggota Contoh B','belum_lunas','Belum Lunas'],['Anggota Contoh C','menunggak','Menunggak']] as [$name,$status,$label])
                        <div class="flex items-center justify-between gap-2 border-b border-kas-border px-3 py-3 last:border-0">
                            <div class="min-w-0"><p class="text-sm font-medium">{{ $name }}</p><p class="text-xs text-kas-outline">Rp 100.000</p></div>
                            <x-ui.badge :status="$status" class="shrink-0">{{ $label }}</x-ui.badge>
                        </div>
                    @endforeach
                </div>
            </div>
        </div>
    </section>
    <section id="fitur" class="scroll-mt-20 border-y border-kas-border/50 bg-kas-background py-10 md:py-14">
        <div class="mx-auto max-w-7xl px-5 md:px-8">
            <h2 class="text-2xl font-bold tracking-tight">Fitur Utama KasKita</h2>
            <p class="mt-2 max-w-2xl text-sm text-slate-600">Alat pencatatan kas kelompok yang rapi untuk Bendahara dan terbuka bagi Anggota.</p>
            <div class="mt-6 grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
                @foreach([
                    ['bill','Pencatatan Iuran','Terbitkan tagihan bulanan dan catat pelunasan penuh anggota secara manual.','bg-kas-primary-container text-kas-primary'],
                    ['clock','Monitoring Tunggakan','Pantau status Lunas, Belum Lunas, dan Menunggak sesuai jatuh tempo.','bg-amber-50 text-kas-warning'],
                    ['expense','Pengelolaan Pengeluaran','Catat pengeluaran kas per kategori lengkap dengan unggahan bukti nota.','bg-kas-surface-container text-slate-700'],
                    ['shield','Transparansi Keuangan','Anggota memantau saldo kas, bukti nota, dan riwayat iuran pribadinya kapan saja.','bg-kas-primary-container text-kas-primary']
                ] as [$icon,$title,$description,$tone])
                    <article class="flex items-start gap-3 rounded-xl border border-kas-border bg-white p-4 lg:flex-col">
                        <span class="grid size-10 shrink-0 place-items-center rounded-lg {{ $tone }}"><x-ui.icon :name="$icon" class="size-5"/></span>
                        <div><h3 class="text-sm font-bold">{{ $title }}</h3><p class="mt-1 text-sm leading-relaxed text-slate-600">{{ $description }}</p></div>
                    </article>
                @endforeach
            </div>
        </div>
    </section>
    <section id="cara-kerja" class="mx-auto max-w-7xl scroll-mt-20 px-5 py-10 md:px-8 md:py-14">
        <h2 class="text-2xl font-bold tracking-tight">Cara Kerja KasKita</h2>
        <p class="mt-2 text-sm text-slate-600">Alur sederhana dengan pemisahan peran Bendahara dan Anggota.</p>
        <div class="mt-6 grid gap-3 md:grid-cols-3">
            @foreach([['Terbitkan Tagihan Bulanan','Bendahara mendaftarkan anggota beserta akunnya dan menentukan nominal serta tenggat iuran.'],['Catat Bayar & Pengeluaran','Pelunasan penuh dicatat manual dan setiap pengeluaran kas dilampiri bukti nota.'],['Pantau & Ekspor Laporan','Anggota melihat transparansi saldo dan nota; Bendahara mengekspor laporan PDF atau Excel.']] as $i => [$title,$description])
                <article class="rounded-xl border border-kas-border bg-kas-background p-4">
                    <span class="text-xs font-semibold text-kas-primary">Langkah {{ $i+1 }}</span><h3 class="mt-2 text-sm font-bold">{{ $title }}</h3><p class="mt-2 text-sm leading-relaxed text-slate-600">{{ $description }}</p>
                </article>
            @endforeach
        </div>
    </section>
</main>
@endsection
