@extends('layouts.dashboard')
@section('title','Laporan Keuangan')
@section('subtitle','Rekapitulasi kas bulanan, pratinjau cetak, dan ekspor dokumen')
@section('mobile-subtitle','Laporan kas bulanan')
@section('content')
@php
    $rupiah=fn ($n)=>($n<0?'−':'').'Rp '.number_format(abs($n),0,',','.');
    $periodFilters=['bulan'=>$report['month'],'tahun'=>$report['year']];
    $dateLabel=fn ($date)=>\Illuminate\Support\Carbon::parse($date)->locale('id')->translatedFormat('d M Y');
@endphp
<div class="flex flex-col gap-3 lg:flex-row lg:flex-wrap lg:items-center lg:justify-between">
    <form action="{{ route('bendahara.laporan.index') }}" method="GET" class="flex flex-wrap items-end gap-2">
        <div class="min-w-0 flex-1 sm:flex-none">
            <label for="bulan" class="sr-only">Bulan</label>
            <select name="bulan" id="bulan" class="kas-field min-w-0" required>
                @for($m=1;$m<=12;$m++)
                    <option value="{{ $m }}" @selected($m===$report['month'])>{{ \Illuminate\Support\Carbon::create(2000,$m,1)->locale('id')->translatedFormat('F') }}</option>
                @endfor
            </select>
        </div>
        <div class="w-24">
            <label for="tahun" class="sr-only">Tahun</label>
            <input type="number" name="tahun" id="tahun" min="2000" max="2100" value="{{ $report['year'] }}" required class="kas-field">
        </div>
        <x-ui.button type="submit" variant="secondary" class="!text-xs">Tampilkan</x-ui.button>
    </form>
    <div class="grid grid-cols-2 gap-2 sm:flex">
        <x-ui.button :href="route('bendahara.laporan.pdf',$periodFilters)" class="!px-3 !text-xs"><x-ui.icon name="bill"/> Ekspor PDF</x-ui.button>
        <x-ui.button :href="route('bendahara.laporan.excel',$periodFilters)" variant="secondary" class="!px-3 !text-xs !text-kas-primary"><x-ui.icon name="report"/> Ekspor Excel</x-ui.button>
    </div>
</div>
@error('bulan')
    <p role="alert" class="mt-2 text-xs text-kas-error">Bulan harus antara 1–12.</p>
@enderror
@error('tahun')
    <p role="alert" class="mt-2 text-xs text-kas-error">Tahun harus antara 2000–2100.</p>
@enderror
<div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
    <x-ui.dashboard-stat label="Saldo Awal" :value="$rupiah($report['opening'])" detail="Sebelum periode ini" icon="wallet"/>
    <x-ui.dashboard-stat label="Total Pemasukan" :value="'+'.$rupiah($report['income'])" detail="Transaksi periode ini" icon="income" tone="success"/>
    <x-ui.dashboard-stat label="Total Pengeluaran" :value="'−'.$rupiah($report['expense'])" detail="Transaksi periode ini" icon="outcome" tone="error"/>
    <x-ui.dashboard-stat label="Saldo Akhir" :value="$rupiah($report['closing'])" detail="Sampai akhir periode ini" icon="wallet" :tone="$report['closing']<0?'error':'success'"/>
</div>
<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <header class="flex items-start justify-between gap-2 p-4">
        <div>
            <h2 class="text-sm font-bold">Pratinjau Laporan Kas Bulanan — {{ $report['periodLabel'] }}</h2>
            <p class="mt-1 text-xs text-slate-500">Disusun oleh {{ $report['author'] }} (Bendahara) • Dibuat {{ $report['generatedAt'] }}</p>
        </div>
        <span class="shrink-0 rounded-md bg-kas-primary-container px-2 py-1 text-[10px] font-semibold text-kas-primary">Siap Ekspor</span>
    </header>
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600">
                <tr>
                    <th scope="col" class="px-4 py-3 font-medium">Tanggal</th>
                    <th scope="col" class="px-4 py-3 font-medium">Uraian Transaksi</th>
                    <th scope="col" class="px-4 py-3 font-medium">Jenis</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Pemasukan</th>
                    <th scope="col" class="px-4 py-3 text-right font-medium">Pengeluaran</th>
                </tr>
            </thead>
            <tbody>
                @forelse($items as $transaction)
                    <tr class="border-b border-kas-border">
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($transaction['date']) }}</td>
                        <td class="break-words px-4 py-3">{{ $transaction['description'] }}</td>
                        <td @class(['px-4 py-3','text-kas-primary'=>$transaction['income']!==null,'text-kas-error'=>$transaction['expense']!==null])>{{ $transaction['type'] }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-kas-primary">{{ $transaction['income']!==null?$rupiah($transaction['income']):'—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-right tabular-nums text-kas-error">{{ $transaction['expense']!==null?$rupiah($transaction['expense']):'—' }}</td>
                    </tr>
                @empty
                    <tr><td colspan="5" class="p-8 text-center text-sm text-slate-500">Tidak ada transaksi pada periode ini.</td></tr>
                @endforelse
            </tbody>
            <tfoot class="bg-kas-background font-semibold">
                <tr><td colspan="3" class="px-4 py-3">Total Transaksi Periode</td><td class="whitespace-nowrap px-4 py-3 text-right text-kas-primary">{{ $rupiah($report['income']) }}</td><td class="whitespace-nowrap px-4 py-3 text-right text-kas-error">{{ $rupiah($report['expense']) }}</td></tr>
            </tfoot>
        </table>
    </div>
    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($items as $transaction)
            <article class="flex items-start justify-between gap-2 rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="min-w-0"><h3 class="break-words text-sm font-medium">{{ $transaction['description'] }}</h3><p class="mt-1 text-xs text-slate-600">{{ $dateLabel($transaction['date']) }} • {{ $transaction['type'] }}</p></div>
                <span @class(['max-w-[48%] min-w-0 shrink-0 break-words text-right text-sm font-semibold tabular-nums','text-kas-primary'=>$transaction['income']!==null,'text-kas-error'=>$transaction['expense']!==null])>{{ $transaction['income']!==null?'+'.$rupiah($transaction['income']):'−'.$rupiah($transaction['expense']) }}</span>
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">Tidak ada transaksi pada periode ini.</p>
        @endforelse
    </div>
    <x-ui.billing-pagination :items="$items" label="transaksi"/>
    <p class="border-t border-kas-border px-4 py-3 text-xs text-slate-500">Ekspor memuat seluruh transaksi pada periode terpilih.</p>
</section>
@endsection
