@extends('layouts.dashboard')
@section('title','Dashboard')
@section('subtitle','Ringkasan kas kelompok & status iuran bulanan')
@section('content')
@php
    $rupiah = fn ($n) => 'Rp '.number_format($n, 0, ',', '.');
    $percent = $counts['total'] ? round(100 * $counts['lunas'] / $counts['total'], 1) : 0;
    $monthLabel = $periodDate->locale('id')->translatedFormat('F Y');
    $dateLabel = fn ($date) => $date->locale('id')->translatedFormat('d M Y');
    $periodFilters = ['bulan'=>$periodDate->month, 'tahun'=>$periodDate->year];
@endphp
<div class="flex flex-col gap-3">
    <div class="flex flex-col gap-3 xl:flex-row xl:items-start xl:justify-between">
        <div class="min-w-0">
            <h2 class="text-lg font-bold tracking-tight lg:text-xl">Ringkasan Periode {{ $monthLabel }}</h2>
            <p class="mt-1 text-xs leading-relaxed text-slate-600">
                {{ $activeMembers }} anggota aktif
                @if($period)
                    • Iuran bulanan {{ $rupiah($period->amount) }}
                    • Jatuh tempo {{ $dateLabel($period->due_date) }}
                @else
                    • Tagihan belum diterbitkan untuk periode ini
                @endif
            </p>
        </div>
        <form method="GET" action="{{ route('bendahara.dashboard') }}" class="flex shrink-0 items-center gap-2">
            <label for="periode" class="sr-only">Pilih periode</label>
            <input type="month" id="periode" name="periode" value="{{ $periodDate->format('Y-m') }}" min="2000-01" max="2100-12" required class="kas-field min-w-0 flex-1 !min-h-9 !py-2 !text-xs md:flex-none">
            <x-ui.button type="submit" variant="secondary" class="!min-h-9 !px-3 !py-2 !text-xs">Tampilkan</x-ui.button>
        </form>
    </div>
    @error('periode')
        <p role="alert" class="text-xs text-kas-error">Pilih periode yang valid (2000–2100).</p>
    @enderror
    <div class="grid grid-cols-2 gap-2 sm:flex sm:justify-end">
        <x-ui.button :href="route('bendahara.pembayaran.index',array_merge($periodFilters,['modal'=>'create']))" class="!px-2 !text-xs"><x-ui.icon name="plus"/> <span>Catat Pembayaran</span></x-ui.button>
        <x-ui.button :href="route('bendahara.pengeluaran.index',array_merge($periodFilters,['modal'=>'create']))" variant="secondary" class="!px-2 !text-xs"><x-ui.icon name="expense"/> <span>Catat Pengeluaran</span></x-ui.button>
    </div>
</div>
<div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
    <x-ui.dashboard-stat label="Saldo Kas" :value="$rupiah($balance)" detail="Saldo kumulatif saat ini" icon="wallet" tone="success"/>
    <x-ui.dashboard-stat label="Total Pemasukan" :value="$rupiah($income)" :detail="$incomeCount.' transaksi periode ini'" icon="income" tone="success"/>
    <x-ui.dashboard-stat label="Total Pengeluaran" :value="$rupiah($expense)" :detail="$expenseCount.' transaksi periode ini'" icon="outcome"/>
    <x-ui.dashboard-stat label="Total Tunggakan" :value="$rupiah($overdueTotal)" :detail="'Belum dibayar: '.$rupiah($unpaidTotal).' (semua periode)'" icon="alert" :tone="$overdueTotal>0?'error':'neutral'"/>
</div>
<section class="kas-dashboard-card mt-4">
    <div class="flex items-start justify-between gap-2">
        <div><h2 class="text-sm font-bold">Status Pembayaran Iuran Bulanan</h2>
            <p class="mt-1 text-xs text-slate-500">{{ $monthLabel }} • {{ $counts['total'] }} tagihan</p></div>
        <span class="shrink-0 text-sm font-bold text-kas-primary">{{ $counts['total'] ? number_format($percent, fmod($percent,1)?1:0,',','.').'% Lunas' : '—' }}</span>
    </div>
    <div class="my-4 flex h-2.5 overflow-hidden rounded-full bg-kas-surface-container" role="img" aria-label="{{ $counts['lunas'] }} lunas, {{ $counts['belum_lunas'] }} belum lunas, {{ $counts['menunggak'] }} menunggak">
        @if($counts['total'])
            @foreach(['lunas'=>'bg-kas-brand','belum_lunas'=>'bg-kas-warning','menunggak'=>'bg-kas-error'] as $key=>$color)
                <span class="{{ $color }}" style="width: {{ 100*$counts[$key]/$counts['total'] }}%"></span>
            @endforeach
        @endif
    </div>
    <div class="grid grid-cols-3 gap-2">
        @foreach(['lunas'=>['Lunas','bg-kas-brand'],'belum_lunas'=>['Belum Lunas','bg-kas-warning'],'menunggak'=>['Menunggak','bg-kas-error']] as $key=>$info)
            <a href="{{ route('bendahara.tagihan.index',array_merge($periodFilters,['status'=>$key])) }}" class="flex min-w-0 flex-col items-center justify-between gap-1 rounded-lg border border-transparent bg-kas-background p-2 hover:border-kas-border sm:flex-row">
                <span class="flex items-center gap-1 text-center text-[10px] text-slate-600 sm:text-xs"><span class="size-2 shrink-0 rounded-full {{ $info[1] }}"></span>{{ $info[0] }}</span>
                <span class="text-xs font-semibold">{{ $counts[$key] }}<span class="hidden md:inline"> Tagihan</span></span>
            </a>
        @endforeach
    </div>
    @if(!$counts['total'])
        <p class="mt-3 text-xs text-slate-500">Belum ada tagihan periode ini. <a href="{{ route('bendahara.tagihan.index',$periodFilters) }}" class="font-semibold text-kas-primary">Kelola periode</a></p>
    @endif
</section>
<div class="mt-4 grid gap-4 xl:grid-cols-[1.45fr_1fr]">
    <section class="order-2 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs xl:order-1">
        <header class="flex flex-wrap items-start justify-between gap-2 p-4">
            <div><h2 class="text-sm font-bold">Transaksi Terbaru</h2><p class="mt-1 text-xs text-slate-500">Pemasukan dan pengeluaran periode dipilih</p></div>
            <div class="flex flex-wrap gap-2 text-xs font-semibold text-kas-primary">
                <a href="{{ route('bendahara.pembayaran.index',$periodFilters) }}" class="hover:underline">Pemasukan</a>
                <a href="{{ route('bendahara.pengeluaran.index',$periodFilters) }}" class="hover:underline">Pengeluaran</a>
            </div>
        </header>
        <div class="hidden grid-cols-[100px_1fr_auto] gap-2 bg-kas-surface-container px-4 py-2 text-xs text-slate-600 md:grid"><span>Tanggal</span><span>Keterangan</span><span>Nominal</span></div>
        @forelse($transactions as $transaction)
            <a href="{{ $transaction['income'] ? route('bendahara.pembayaran.show',['payment'=>$transaction['id'],'modal'=>'receipt']) : route('bendahara.pengeluaran.show',['expense'=>$transaction['id'],'modal'=>'receipt']) }}" class="grid grid-cols-[1fr_auto] items-center gap-2 border-b border-kas-border px-4 py-3 last:border-0 hover:bg-kas-background md:grid-cols-[100px_1fr_auto]">
                <span class="hidden text-xs text-slate-500 md:block">{{ $dateLabel($transaction['date']) }}</span>
                <div class="min-w-0"><p class="break-words text-xs font-medium">{{ $transaction['title'] }}</p><p class="mt-1 text-[11px] text-slate-500"><span class="md:hidden">{{ $dateLabel($transaction['date']) }} • </span>{{ $transaction['detail'] }}</p></div>
                <span @class(['whitespace-nowrap text-xs font-semibold tabular-nums','text-kas-primary'=>$transaction['income'],'text-kas-error'=>!$transaction['income']])>{{ $transaction['income'] ? '+' : '−' }}{{ $rupiah($transaction['amount']) }}</span>
            </a>
        @empty
            <p class="border-t border-kas-border p-4 text-sm text-slate-500">Belum ada transaksi pada periode ini.</p>
        @endforelse
    </section>
    <section class="order-1 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs xl:order-2">
        <header class="flex items-start justify-between gap-2 p-4">
            <div><h2 class="text-sm font-bold">Anggota Belum Lunas</h2><p class="mt-1 text-xs text-slate-500">{{ $unpaidCount }} tagihan belum lunas • semua periode</p></div>
            <a href="{{ route('bendahara.tagihan.index',$periodFilters) }}" class="shrink-0 text-xs font-semibold text-kas-primary hover:underline">Kelola</a>
        </header>
        @forelse($unpaid as $bill)
            <a href="{{ route('bendahara.tagihan.show',$bill) }}" class="flex items-center justify-between gap-2 border-t border-kas-border px-4 py-3 hover:bg-kas-background">
                <div class="min-w-0"><p class="break-words text-xs font-medium">{{ $bill->member->user->name }}</p>
                    <p class="mt-1 text-[11px] text-slate-500">{{ \Illuminate\Support\Carbon::create($bill->billingPeriod->year,$bill->billingPeriod->month,1)->locale('id')->translatedFormat('M Y') }} • {{ $rupiah($bill->amount) }}</p></div>
                <x-ui.badge :status="$bill->status->value" class="shrink-0 !px-2 !text-[10px]">{{ $bill->status->label() }}</x-ui.badge>
            </a>
        @empty
            <p class="border-t border-kas-border p-4 text-sm text-slate-500">Tidak ada tagihan belum lunas.</p>
        @endforelse
        @if($unpaidCount>$unpaid->count())
            <p class="border-t border-kas-border p-3 text-xs text-slate-500">Menampilkan {{ $unpaid->count() }} tagihan dengan jatuh tempo terdekat.</p>
        @endif
    </section>
</div>
@endsection
