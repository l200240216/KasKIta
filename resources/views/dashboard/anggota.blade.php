@extends('layouts.dashboard')
@section('title','Dashboard Anggota')
@section('subtitle','Akses informasi kas kelompok & iuran pribadi (Hanya Baca)')
@section('content')
@php
    $rupiah = fn ($n) => 'Rp '.number_format($n,0,',','.');
    $dateLabel = fn ($date) => $date->locale('id')->translatedFormat('d M Y');
    $monthLabel = now()->locale('id')->translatedFormat('F Y');
@endphp
<div class="grid grid-cols-2 gap-3 xl:grid-cols-4">
    <x-ui.dashboard-stat label="Saldo Kas Kelompok" :value="$rupiah($balance)" :detail="'Per '.$monthLabel" icon="wallet" tone="success"/>
    <a href="{{ $bill ? route('anggota.iuran.show',$bill) : route('anggota.iuran.index') }}" class="block min-w-0 rounded-xl hover:ring-1 hover:ring-kas-primary">
        <x-ui.dashboard-stat label="Tagihan Bulan Ini" :value="$bill?$rupiah($bill->amount):'—'" :detail="$bill?$monthLabel:'Belum diterbitkan'" icon="bill"/>
    </a>
    <div class="kas-dashboard-card flex flex-col justify-between gap-3">
        <div class="flex items-start justify-between gap-1"><span class="text-xs font-medium text-slate-600">Status Pembayaran Saya</span><span class="grid size-8 shrink-0 place-items-center rounded-md bg-kas-surface-container text-kas-primary"><x-ui.icon name="check"/></span></div>
        <div>
            @if($bill)
                <x-ui.badge :status="$bill->status->value">{{ $bill->status->label() }}</x-ui.badge>
                <p class="mt-1 text-xs text-slate-500">{{ $bill->payment ? 'Dibayar '.$dateLabel($bill->payment->paid_at) : 'Jatuh tempo '.$dateLabel($bill->billingPeriod->due_date) }}</p>
            @else
                <p class="text-sm font-semibold">Belum ada tagihan</p>
            @endif
        </div>
    </div>
    <x-ui.dashboard-stat label="Tunggakan Pribadi" :value="$rupiah($personalOverdue)" :detail="$personalOverdue?'Tagihan lewat jatuh tempo':'Tidak ada tagihan tertunggak'" icon="shield" :tone="$personalOverdue?'error':'neutral'"/>
</div>
<div class="mt-4 grid gap-4 xl:grid-cols-2">
    <section class="overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
        <header class="flex items-start justify-between gap-2 p-4">
            <div><h2 class="text-sm font-bold">Riwayat Pembayaran Saya</h2><p class="mt-1 text-xs text-slate-500">Catatan pelunasan iuran pribadi Anda</p></div>
            <a href="{{ route('anggota.riwayat.index') }}" class="shrink-0 text-xs font-semibold text-kas-primary hover:underline">Lihat Semua</a>
        </header>
        <div class="hidden grid-cols-[1fr_1fr_auto_auto] gap-3 bg-kas-surface-container px-4 py-2 text-xs text-slate-600 md:grid"><span>Periode</span><span>Tanggal</span><span>Nominal</span><span>Status</span></div>
        @forelse($history as $payment)
            <a href="{{ route('anggota.riwayat.show',$payment) }}" class="grid grid-cols-[1fr_auto] items-center gap-2 border-b border-kas-border px-4 py-3 last:border-0 hover:bg-kas-background md:grid-cols-[1fr_1fr_auto_auto] md:gap-3">
                <div class="text-xs font-medium">{{ \Illuminate\Support\Carbon::create($payment->bill->billingPeriod->year,$payment->bill->billingPeriod->month,1)->locale('id')->translatedFormat('F Y') }}<p class="mt-1 text-[11px] font-normal text-slate-500 md:hidden">Dibayar {{ $dateLabel($payment->paid_at) }}</p></div>
                <span class="hidden text-xs text-slate-500 md:block">{{ $dateLabel($payment->paid_at) }}</span>
                <span class="text-right text-xs font-semibold">{{ $rupiah($payment->amount) }}</span>
                <span class="col-start-2 justify-self-end md:col-start-auto"><x-ui.badge status="lunas">Lunas</x-ui.badge></span>
            </a>
        @empty
            <p class="border-t border-kas-border p-4 text-sm text-slate-500">Belum ada pembayaran iuran Anda.</p>
        @endforelse
    </section>
    <section class="overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
        <header class="flex items-start justify-between gap-2 p-4">
            <div><h2 class="text-sm font-bold">Pengeluaran Kas Terbaru</h2><p class="mt-1 text-xs text-slate-500">Transparansi penggunaan kas beserta bukti nota</p></div>
            <a href="{{ route('anggota.pengeluaran.index') }}" class="shrink-0 text-xs font-semibold text-kas-primary hover:underline">Lihat Semua</a>
        </header>
        @forelse($expenses as $expense)
            <div class="flex items-center justify-between gap-2 border-t border-kas-border px-4 py-3">
                <div class="min-w-0"><p class="break-words text-xs font-medium">{{ $expense->description }}</p><p class="mt-1 text-[11px] text-slate-500">{{ $dateLabel($expense->spent_at) }} • {{ $rupiah($expense->amount) }}</p></div>
                @if($receiptAvailable->get($expense->id,false))
                    <x-ui.button :href="route('anggota.pengeluaran.show',$expense)" variant="secondary" class="shrink-0 !min-h-8 !px-2 !py-1 !text-xs"><x-ui.icon name="bill"/> Nota</x-ui.button>
                @else
                    <a href="{{ route('anggota.pengeluaran.show',$expense) }}" class="shrink-0 text-xs text-kas-error hover:underline">Nota tidak tersedia</a>
                @endif
            </div>
        @empty
            <p class="border-t border-kas-border p-4 text-sm text-slate-500">Belum ada pengeluaran.</p>
        @endforelse
    </section>
</div>
@endsection
