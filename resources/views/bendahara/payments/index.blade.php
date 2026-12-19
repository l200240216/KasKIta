@extends('layouts.dashboard')
@section('title','Pembayaran')
@section('subtitle','Catat & kelola transaksi pelunasan penuh anggota')
@section('mobile-subtitle','Total bulan ini: Rp '.number_format($total,0,',','.'))
@section('header-actions')
    <x-ui.button :href="route('bendahara.pembayaran.index',array_merge($filters,['modal'=>'create']))" class="!px-3 !text-xs"><x-ui.icon name="plus"/> Catat</x-ui.button>
@endsection
@section('content')
@php
    $rupiah=fn ($n)=>'Rp '.number_format($n,0,',','.');
    $monthLabel=fn ($period)=>\Illuminate\Support\Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
    $dateLabel=fn ($date)=>$date->locale('id')->translatedFormat('d M Y');
@endphp
<div class="flex items-center justify-between gap-4">
    <div><h2 class="hidden text-xl font-bold tracking-tight lg:block">Riwayat Pembayaran Iuran</h2><p class="text-xs leading-relaxed text-slate-600">Pembayaran dicatat penuh (1x lunas) sesuai nominal tagihan tanpa cicilan.</p></div>
    <div class="hidden lg:block"><x-ui.button :href="route('bendahara.pembayaran.index',array_merge($filters,['modal'=>'create']))"><x-ui.icon name="plus"/> Catat Pembayaran</x-ui.button></div>
</div>
@if(session('success'))
    <p role="status" class="mt-3 rounded-lg bg-kas-primary-container px-4 py-3 text-sm text-kas-primary">{{ session('success') }}</p>
@endif

<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <form method="GET" action="{{ route('bendahara.pembayaran.index') }}" class="grid gap-2 border-b border-kas-border p-3 md:flex md:flex-wrap md:items-center">
        <div class="relative md:w-56">
            <label for="payment-q" class="sr-only">Cari anggota atau referensi</label>
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/>
            <input id="payment-q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Cari nama anggota..." class="kas-field !pl-10">
        </div>
        <label for="payment-method" class="sr-only">Metode pembayaran</label>
        <select id="payment-method" name="method" class="kas-field md:w-auto">
            <option value="" @selected($method===null)>Semua Metode</option>
            @foreach(\App\Enums\PaymentMethod::cases() as $m)
                <option value="{{ $m->value }}" @selected($method===$m->value)>{{ $m->label() }}</option>
            @endforeach
        </select>
        <div class="flex items-center gap-2">
            <label for="payment-month" class="sr-only">Bulan transaksi</label>
            <select id="payment-month" name="bulan" class="kas-field min-w-0 flex-1 md:w-auto">
                @for($i=1;$i<=12;$i++)
                    <option value="{{ $i }}" @selected($i===$month)>{{ \Illuminate\Support\Carbon::create(2000,$i,1)->locale('id')->translatedFormat('F') }}</option>
                @endfor
            </select>
            <label for="payment-year" class="sr-only">Tahun transaksi</label>
            <input id="payment-year" name="tahun" type="number" min="2000" max="2100" value="{{ $year }}" class="kas-field !w-24" required>
        </div>
        <x-ui.button type="submit" variant="secondary" class="!text-xs">Tampilkan</x-ui.button>
        @if($q!=='' || $method!==null)
            <a href="{{ route('bendahara.pembayaran.index',['bulan'=>$month,'tahun'=>$year]) }}" class="text-xs font-semibold text-kas-primary">Reset</a>
        @endif
        <p class="ml-auto text-xs text-slate-600">Total periode transaksi: <strong class="text-slate-900">{{ $rupiah($total) }}</strong></p>
    </form>
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600"><tr>
                <th class="px-4 py-3 font-medium">Nama Anggota</th><th class="px-4 py-3 font-medium">Periode Tagihan</th><th class="px-4 py-3 font-medium">Tanggal Bayar</th><th class="px-4 py-3 font-medium">Nominal</th><th class="px-4 py-3 font-medium">Metode</th><th class="px-4 py-3 font-medium">Status</th><th class="px-4 py-3 text-right font-medium">Aksi</th>
            </tr></thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr class="border-b border-kas-border last:border-0">
                        <td class="px-4 py-3 font-medium">{{ $payment->bill->member->user->name }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $monthLabel($payment->bill->billingPeriod) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($payment->paid_at) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 font-medium text-kas-primary">{{ $rupiah($payment->amount) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $payment->method->label() }}</td>
                        <td class="px-4 py-3"><x-ui.badge status="lunas">Lunas</x-ui.badge></td>
                        <td class="px-4 py-3"><x-ui.payment-actions :payment="$payment" :filters="$filters"/></td>
                    </tr>
                @empty
                    <tr><td colspan="7" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada pembayaran yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($payments as $payment)
            <article class="rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><h3 class="break-words text-sm font-bold">{{ $payment->bill->member->user->name }}</h3><p class="mt-1 text-xs text-slate-600">{{ $monthLabel($payment->bill->billingPeriod) }}</p><p class="mt-1 text-xs text-slate-600">{{ $dateLabel($payment->paid_at) }} • {{ $payment->method->label() }}</p></div>
                    <x-ui.badge status="lunas" class="shrink-0">Lunas</x-ui.badge>
                </div>
                <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-kas-border pt-3">
                    <span class="font-semibold text-kas-primary">{{ $rupiah($payment->amount) }}</span>
                    <x-ui.payment-actions :payment="$payment" :filters="$filters"/>
                </div>
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">Tidak ada pembayaran yang sesuai.</p>
        @endforelse
    </div>
    <x-ui.billing-pagination :items="$payments" label="pembayaran"/>
</section>
@if($modal)
    @include('bendahara.payments.modal')
@endif
@endsection
