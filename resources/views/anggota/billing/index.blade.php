@extends('layouts.dashboard')
@section('title','Iuran Saya')
@section('subtitle', $qrisAvailable ? 'Tagihan iuran pribadi dan pembayaran QRIS Sandbox' : 'Tagihan iuran bulanan dan status pelunasan Anda (Hanya Baca)')
@if($qrisAvailable)
    @section('mobile-subtitle', auth()->user()->name.' • Iuran Pribadi')
@endif
@section('content')
@php
    $rupiah = fn ($n) => 'Rp '.number_format($n,0,',','.');
    $monthLabel = fn ($period) => \Illuminate\Support\Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
    $dateLabel = fn ($date) => $date->locale('id')->translatedFormat('d M Y');
@endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    <x-ui.dashboard-stat label="Iuran Bulan Ini" :value="$current ? $rupiah($current->amount) : '—'" :detail="$current ? $monthLabel($current->billingPeriod).' • '.$current->status->label() : 'Belum ada tagihan'" icon="bill" tone="success"/>
    <x-ui.dashboard-stat label="Total Tunggakan" :value="$rupiah($overdue)" :detail="$overdue ? 'Tagihan lewat jatuh tempo' : 'Tidak ada tagihan tertunggak'" icon="shield" :tone="$overdue ? 'error' : 'neutral'"/>
    <div class="hidden lg:block"><x-ui.dashboard-stat :label="'Total Terbayar ('.$year.')'" :value="$rupiah($annualPaid)" :detail="$paidCount.' dari '.$totalCount.' periode lunas'" icon="check" tone="success"/></div>
</div>
<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <div class="flex flex-col gap-3 border-b border-kas-border p-4 lg:flex-row lg:items-center lg:justify-between">
        <div class="hidden lg:block"><h2 class="text-sm font-bold">Daftar Tagihan Bulanan</h2><p class="mt-1 text-xs text-slate-500">Riwayat tagihan iuran pribadi dan status pelunasan.</p></div>
        <form method="GET" action="{{ route('anggota.iuran.index') }}" class="flex flex-wrap items-center gap-2">
            <label for="my-year" class="sr-only">Tahun</label>
            <select id="my-year" name="tahun" class="kas-field min-w-0 flex-1 lg:w-auto">
                @foreach($years as $y)
                    <option value="{{ $y }}" @selected((int)$y === $year)>Tahun {{ $y }}</option>
                @endforeach
            </select>
            <label for="my-status" class="sr-only">Status tagihan</label>
            <select id="my-status" name="status" class="kas-field min-w-0 flex-1 lg:w-auto">
                <option value="" @selected($status === null)>Semua Status</option>
                @foreach(\App\Enums\BillStatus::cases() as $s)
                    <option value="{{ $s->value }}" @selected($s->value === $status)>{{ $s->label() }}</option>
                @endforeach
            </select>
            <x-ui.button type="submit" variant="secondary" class="!px-3 !text-xs">Tampilkan</x-ui.button>
        </form>
    </div>
    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600"><tr>
                <th class="px-4 py-3 font-medium">Periode Tagihan</th><th class="px-4 py-3 font-medium">Jatuh Tempo</th><th class="px-4 py-3 font-medium">Nominal</th><th class="px-4 py-3 font-medium">Status</th><th class="px-4 py-3 font-medium">Tanggal Lunas</th><th class="px-4 py-3 text-right font-medium">Aksi</th>
            </tr></thead>
            <tbody>
                @forelse($bills as $bill)
                    <tr class="border-b border-kas-border last:border-0">
                        <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $monthLabel($bill->billingPeriod) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($bill->billingPeriod->due_date) }}</td>
                        <td class="whitespace-nowrap px-4 py-3 font-medium">{{ $rupiah($bill->amount) }}</td>
                        <td class="px-4 py-3"><x-ui.badge :status="$bill->status->value">{{ $bill->status->label() }}</x-ui.badge></td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $bill->payment ? $dateLabel($bill->payment->paid_at) : '—' }}</td>
                        <td class="px-4 py-3 text-right">
                            <div class="flex flex-wrap items-center justify-end gap-2">
                                <a href="{{ route('anggota.iuran.show',array_merge($filters,['bill'=>$bill])) }}" class="kas-mini-button !text-kas-primary"><x-ui.icon name="eye"/> Detail</a>
                                @if($qrisAvailable && ! $bill->payment && $bill->amount > 0)
                                    <a href="{{ route('anggota.iuran.show',array_merge($filters,['bill'=>$bill])) }}" class="kas-mini-button !bg-kas-primary !text-white hover:!bg-emerald-800"><x-ui.icon name="qris"/> Bayar QRIS</a>
                                @endif
                            </div>
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada tagihan yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($bills as $bill)
            <article class="rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0"><p class="text-sm font-medium">{{ $monthLabel($bill->billingPeriod) }}</p><p class="mt-1 text-xs text-slate-600">Jatuh tempo {{ $dateLabel($bill->billingPeriod->due_date) }}</p>
                        <p @class(['mt-1 text-xs','text-kas-primary'=>$bill->payment !== null,'text-kas-error'=>$bill->status === \App\Enums\BillStatus::Menunggak,'text-kas-warning'=>$bill->status === \App\Enums\BillStatus::BelumLunas])>{{ $bill->payment ? 'Lunas '.$dateLabel($bill->payment->paid_at) : $bill->status->label() }}</p></div>
                    <div class="shrink-0 text-right"><p class="text-sm font-bold">{{ $rupiah($bill->amount) }}</p><a href="{{ route('anggota.iuran.show',array_merge($filters,['bill'=>$bill])) }}" class="kas-mini-button mt-2 !text-kas-primary"><x-ui.icon name="eye"/> Detail</a></div>
                </div>
                @if($qrisAvailable && ! $bill->payment && $bill->amount > 0)
                    <div class="mt-3 border-t border-kas-border pt-3">
                        <x-ui.button :href="route('anggota.iuran.show',array_merge($filters,['bill'=>$bill]))" class="w-full !min-h-9 !py-2 !text-xs"><x-ui.icon name="qris"/> Bayar QRIS</x-ui.button>
                    </div>
                @endif
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">Tidak ada tagihan yang sesuai.</p>
        @endforelse
    </div>
    <x-ui.billing-pagination :items="$bills"/>
</section>
@if($selected)
    @php
        $closeUrl = route('anggota.iuran.index',$filters);
    @endphp
    <x-ui.modal title="Detail Iuran Saya" :close-url="$closeUrl">
        <x-ui.bill-detail :bill="$selected"/>
        @if($qrisAvailable && ($qrisAttempt || ! $selected->payment))
            @include('anggota.billing.qris-panel',['bill'=>$selected,'attempt'=>$qrisAttempt])
        @endif
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
@endsection
