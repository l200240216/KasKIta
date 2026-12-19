@extends('layouts.guest')
@section('title', 'Verifikasi Fondasi KasKita')
@section('content')
<main class="bg-kas-background">
    <section class="mx-auto min-h-[65vh] max-w-6xl px-5 py-12 md:px-8">
        <div class="mb-6 flex flex-wrap items-center justify-between gap-4">
            <div><h1 class="text-2xl font-bold tracking-tight">Verifikasi Fondasi KasKita</h1><p class="mt-1 text-sm text-slate-600">Halaman development lokal. Modul operasional belum dibuka.</p></div>
            <x-ui.badge :status="$ready ? 'success' : 'warning'">{{ $ready ? 'Database siap' : 'Database perlu setup' }}</x-ui.badge>
        </div>
        @if(!$ready)
            <x-ui.card><h2 class="font-bold">Periksa database dan migration</h2><p class="mt-2 text-sm text-slate-600">Pastikan .env mengarah pada MySQL lokal yang benar dan jalankan php artisan migrate. Lihat README_SETUP.md.</p></x-ui.card>
        @else
            @php($rupiah = fn($amount) => 'Rp'.number_format($amount, 0, ',', '.'))
            <div class="grid grid-cols-1 gap-4 sm:grid-cols-2 lg:grid-cols-4">
                <x-ui.stat-card label="Saldo Kas" :value="$rupiah($stats['balance'])" detail="Kumulatif"/>
                <x-ui.stat-card label="Total Pemasukan" :value="$rupiah($stats['income'])" detail="Kumulatif"/>
                <x-ui.stat-card label="Total Pengeluaran" :value="$rupiah($stats['expense'])" detail="Kumulatif"/>
                <x-ui.stat-card label="Tunggakan Jatuh Tempo" :value="$rupiah($stats['overdue'])" detail="Seluruh periode"/>
            </div>
            <div class="mt-5 grid gap-4 md:grid-cols-2">
                <x-ui.card><h2 class="font-bold">Koneksi dan skema database</h2>
                    <dl class="mt-3 grid grid-cols-2 gap-3 text-sm">
                        <dt class="text-slate-600">Driver</dt><dd class="text-right font-semibold">{{ config('database.default') }}</dd>
                        @foreach($counts as $name => $count)<dt class="text-slate-600">{{ $name }}</dt><dd class="text-right font-semibold">{{ $count }}</dd>@endforeach
                    </dl>
                </x-ui.card>
                <x-ui.card><h2 class="font-bold">Validasi perhitungan</h2>
                    <p class="mt-3 text-sm text-slate-600">Total seluruh tagihan belum dibayar</p><p class="text-2xl font-bold">{{ $rupiah($stats['unpaid']) }}</p>
                    <p class="mt-6 text-sm text-slate-600">Angka berasal dari database aktual; tidak di-hardcode.</p>
                    @if($counts['Akun'] === 0)<p class="mt-3 text-sm text-kas-warning">Data belum tersedia. Aktifkan demo sesuai README untuk menguji skenario contoh.</p>@endif
                </x-ui.card>
            </div>
        @endif
        <div class="mt-6 rounded-xl border border-kas-border bg-white p-4 text-sm leading-relaxed text-slate-600">Langkah berikutnya: Phase 3 (Authentication dan RBAC). Halaman ini hanya untuk local development.</div>
    </section>
</main>
@endsection
