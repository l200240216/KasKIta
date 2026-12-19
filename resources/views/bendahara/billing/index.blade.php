@extends('layouts.dashboard')
@section('title','Tagihan Iuran')
@section('subtitle','Kelola periode tagihan iuran bulanan & status pelunasan anggota')
@section('mobile-subtitle', $period ? 'Jatuh tempo '.$period->due_date->locale('id')->translatedFormat('d M Y') : 'Tagihan belum diterbitkan')
@section('header-actions')
    <x-ui.button :href="route('bendahara.tagihan.index',array_merge($filters,['modal'=>'create']))" class="!px-3 !text-xs"><x-ui.icon name="plus"/> Buat</x-ui.button>
@endsection
@section('content')
@php
    $rupiah = fn ($n) => 'Rp '.number_format($n,0,',','.');
    $monthLabel = fn ($m,$y) => \Illuminate\Support\Carbon::create($y,$m,1)->locale('id')->translatedFormat('F Y');
    $dateLabel = fn ($date) => $date->locale('id')->translatedFormat('d M Y');
@endphp
@if(session('success'))
    <div role="status" class="mb-3 rounded-lg bg-kas-primary-container px-4 py-3 text-sm text-kas-primary"><x-ui.icon name="check" class="mr-1 inline-block"/> {{ session('success') }}</div>
@endif
<div class="flex flex-col gap-3 lg:flex-row lg:items-center lg:justify-between">
    <form method="GET" action="{{ route('bendahara.tagihan.index') }}" class="flex flex-wrap items-center gap-2">
        <div class="min-w-0 flex-1 lg:flex-none">
            <label for="bulan" class="sr-only">Bulan</label>
            <select id="bulan" name="bulan" class="kas-field">
                @for($m=1;$m<=12;$m++)
                    <option value="{{ $m }}" @selected($m === $month)>{{ \Illuminate\Support\Carbon::create(2000,$m,1)->locale('id')->translatedFormat('F') }}</option>
                @endfor
            </select>
        </div>
        <div class="min-w-0 flex-1 lg:flex-none">
            <label for="tahun" class="sr-only">Tahun</label>
            <select id="tahun" name="tahun" class="kas-field">
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected((int)$y === $year)>{{ $y }}</option>
                @endforeach
            </select>
        </div>
        <x-ui.button type="submit" variant="secondary" class="!text-xs">Tampilkan</x-ui.button>
        @if($period)
            <span class="hidden text-xs text-slate-600 lg:inline">Jatuh tempo: <strong>{{ $dateLabel($period->due_date) }}</strong></span>
        @endif
    </form>
    <div class="hidden lg:block">
        <x-ui.button :href="route('bendahara.tagihan.index',array_merge($filters,['modal'=>'create']))"><x-ui.icon name="plus"/> Buat Tagihan Bulanan</x-ui.button>
    </div>
</div>
<div class="mt-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
    <x-ui.dashboard-stat label="Nominal Iuran" :value="$period ? $rupiah($period->amount) : '—'" detail="1 kali bayar penuh" icon="payment" tone="success"/>
    <x-ui.dashboard-stat label="Anggota Ditagih" :value="$counts['total'].' Anggota'" :detail="$monthLabel($month,$year)" icon="users"/>
    <x-ui.dashboard-stat label="Status Tagihan" :value="$counts['lunas'].' Lunas'" :detail="$counts['belum_lunas'].' belum lunas, '.$counts['menunggak'].' menunggak'" icon="check" tone="success"/>
    <x-ui.dashboard-stat label="Total Tunggakan" :value="$rupiah($overdue)" :detail="'Belum dibayar: '.$rupiah($unpaid)" icon="alert" tone="error"/>
</div>
@if($period)
    <div class="mt-3 flex flex-wrap items-center justify-end gap-2">
        <a href="{{ route('bendahara.tagihan.index',array_merge($filters,['modal'=>'edit'])) }}" class="kas-mini-button">Edit Periode</a>
        <a href="{{ route('bendahara.tagihan.index',array_merge($filters,['modal'=>'delete'])) }}" class="kas-mini-button !text-kas-error"><x-ui.icon name="trash"/> Hapus Periode</a>
    </div>
@endif
<section class="mt-3 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <form method="GET" action="{{ route('bendahara.tagihan.index') }}" class="grid gap-2 border-b border-kas-border p-3 md:flex md:flex-wrap md:items-center">
        <input type="hidden" name="bulan" value="{{ $month }}">
        <input type="hidden" name="tahun" value="{{ $year }}">
        <label for="bill-q" class="sr-only">Cari nama anggota</label>
        <div class="relative md:w-64">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/>
            <input id="bill-q" type="search" name="q" maxlength="100" value="{{ $q }}" class="kas-field !pl-10" placeholder="Cari nama anggota...">
        </div>
        <label for="bill-status" class="sr-only">Status tagihan</label>
        <select name="status" id="bill-status" class="kas-field md:w-auto">
            <option value="" @selected($status === null)>Semua Status</option>
            @foreach(\App\Enums\BillStatus::cases() as $s)
                <option value="{{ $s->value }}" @selected($status === $s->value)>{{ $s->label() }}</option>
            @endforeach
        </select>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" class="!text-xs">Cari</x-ui.button>
            @if($q !== '' || $status !== null)
                <a href="{{ route('bendahara.tagihan.index',['bulan'=>$month,'tahun'=>$year]) }}" class="text-xs font-semibold text-kas-primary">Reset</a>
            @endif
        </div>
        <p class="ml-auto text-xs text-slate-500">Pembayaran hanya dapat dilakukan penuh (1x lunas).</p>
    </form>
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600"><tr>
                <th class="px-4 py-3 font-medium">Nama Anggota</th><th class="px-4 py-3 font-medium">Periode</th><th class="px-4 py-3 font-medium">Nominal</th><th class="px-4 py-3 font-medium">Jatuh Tempo</th><th class="px-4 py-3 font-medium">Status</th><th class="px-4 py-3 text-right font-medium">Aksi</th>
            </tr></thead>
            <tbody>
                @forelse($bills as $bill)
                    <tr class="border-b border-kas-border last:border-0">
                        <td class="px-4 py-3 font-medium">{{ $bill->member->user->name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $monthLabel($month,$year) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $rupiah($bill->amount) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($bill->billingPeriod->due_date) }}</td>
                        <td class="px-4 py-3"><x-ui.badge :status="$bill->status->value">{{ $bill->status->label() }}</x-ui.badge></td>
                        <td class="px-4 py-3"><x-ui.bill-actions :bill="$bill" :filters="$filters"/></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">{{ $period ? 'Tidak ada tagihan yang sesuai.' : 'Tagihan belum diterbitkan untuk periode ini.' }}</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($bills as $bill)
            <article class="rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><h3 class="break-words text-sm font-bold">{{ $bill->member->user->name }}</h3><p class="mt-1 text-xs text-slate-600">{{ $monthLabel($month,$year) }} • Jatuh tempo {{ $dateLabel($bill->billingPeriod->due_date) }}</p></div>
                    <x-ui.badge :status="$bill->status->value" class="shrink-0">{{ $bill->status->label() }}</x-ui.badge>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-kas-border pt-3"><span class="font-semibold">{{ $rupiah($bill->amount) }}</span><x-ui.bill-actions :bill="$bill" :filters="$filters"/></div>
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">{{ $period ? 'Tidak ada tagihan yang sesuai.' : 'Tagihan belum diterbitkan untuk periode ini.' }}</p>
        @endforelse
    </div>
    <x-ui.billing-pagination :items="$bills"/>
</section>
@if($modal)
    @include('bendahara.billing.modal')
@endif
@endsection
