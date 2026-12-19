@extends('layouts.dashboard')
@section('title','Riwayat Pembayaran')
@section('subtitle','Akses pembayaran iuran pribadi yang telah dicatat oleh Bendahara')
@section('content')
@php
    $rupiah=fn ($n)=>'Rp '.number_format($n,0,',','.');
    $monthLabel=fn ($period)=>\Illuminate\Support\Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
    $dateLabel=fn ($date)=>$date->locale('id')->translatedFormat('d M Y');
@endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    <x-ui.dashboard-stat :label="'Total Setoran '.$year" :value="$rupiah($total)" :detail="$paidCount.' transaksi lunas'" icon="wallet" tone="success"/>
    <x-ui.dashboard-stat label="Pembayaran Terakhir" :value="$latest ? $dateLabel($latest->paid_at) : '—'" :detail="$latest ? $latest->method->label() : 'Belum ada pembayaran'" icon="history"/>
    <div class="hidden lg:block"><x-ui.dashboard-stat label="Metode Dominan" :value="$dominant ? $dominant->label() : '—'" detail="Metode terbanyak pada tahun dipilih" icon="payment"/></div>
</div>
<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <div class="flex flex-col gap-3 border-b border-kas-border p-3 lg:flex-row lg:items-center lg:justify-between">
        <div class="hidden lg:block"><h2 class="text-sm font-bold">Catatan Pelunasan Iuran</h2><p class="mt-1 text-xs text-slate-500">Daftar transaksi pembayaran penuh pribadi Anda.</p></div>
        <form method="GET" action="{{ route('anggota.riwayat.index') }}" class="grid gap-2 md:flex md:flex-wrap md:items-center">
            <div class="relative md:w-56">
                <label for="history-q" class="sr-only">Cari periode atau kode referensi</label>
                <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/>
                <input id="history-q" type="search" name="q" value="{{ $q }}" placeholder="Cari periode atau kode referensi..." maxlength="100" class="kas-field !pl-10">
            </div>
            <label for="history-method" class="sr-only">Metode pembayaran</label>
            <select id="history-method" name="method" class="kas-field md:w-auto">
                <option value="" @selected($method===null)>Semua Metode Pembayaran</option>
                @foreach(\App\Enums\PaymentMethod::cases() as $m)
                    <option value="{{ $m->value }}" @selected($method===$m->value)>{{ $m->label() }}</option>
                @endforeach
            </select>
            <div class="flex items-center gap-2">
                <label for="history-year" class="sr-only">Tahun pembayaran</label>
                <input id="history-year" name="tahun" type="number" min="2000" max="2100" value="{{ $year }}" class="kas-field !w-24" required>
                <x-ui.button type="submit" variant="secondary" class="!text-xs">Tampilkan</x-ui.button>
            </div>
        </form>
    </div>
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600"><tr>
                <th class="px-4 py-3 font-medium">Kode Referensi</th><th class="px-4 py-3 font-medium">Periode</th><th class="px-4 py-3 font-medium">Tanggal Bayar</th><th class="px-4 py-3 font-medium">Metode</th><th class="px-4 py-3 font-medium">Nominal</th><th class="px-4 py-3 text-right font-medium">Bukti</th>
            </tr></thead>
            <tbody>
                @forelse($payments as $payment)
                    <tr class="border-b border-kas-border last:border-0">
                        <td class="max-w-48 break-all px-4 py-3 font-mono text-slate-600">{{ $payment->reference_code }}</td>
                        <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $monthLabel($payment->bill->billingPeriod) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($payment->paid_at) }}</td>
                        <td class="px-4 py-3 text-slate-600">{{ $payment->method->label() }}</td>
                        <td class="whitespace-nowrap px-4 py-3 font-semibold">{{ $rupiah($payment->amount) }}</td>
                        <td class="px-4 py-3 text-right"><a href="{{ route('anggota.riwayat.show',array_merge($filters,['payment'=>$payment])) }}" class="kas-mini-button !text-kas-primary"><x-ui.icon name="bill"/> Lihat Bukti</a></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada pembayaran yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($payments as $payment)
            <article class="flex items-start justify-between gap-2 rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="min-w-0"><p class="text-sm font-medium">{{ $monthLabel($payment->bill->billingPeriod) }}</p><p class="mt-1 text-xs text-slate-600">{{ $dateLabel($payment->paid_at) }} • {{ $payment->method->label() }}</p><p class="mt-1 break-all font-mono text-[10px] text-slate-600">{{ $payment->reference_code }}</p></div>
                <div class="shrink-0 text-right"><p class="text-sm font-bold">{{ $rupiah($payment->amount) }}</p><a href="{{ route('anggota.riwayat.show',array_merge($filters,['payment'=>$payment])) }}" class="kas-mini-button mt-2 !text-kas-primary"><x-ui.icon name="bill"/> Bukti</a></div>
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">Tidak ada pembayaran yang sesuai.</p>
        @endforelse
    </div>
    <x-ui.billing-pagination :items="$payments" label="pembayaran"/>
</section>
@if($selected)
    <x-ui.modal title="Bukti Pembayaran Iuran" :description="$selected->reference_code" :close-url="route('anggota.riwayat.index',$filters)">
        <x-ui.payment-receipt :payment="$selected"/>
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="route('anggota.riwayat.index',$filters)" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
@endsection
