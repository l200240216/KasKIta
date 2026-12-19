@extends('layouts.dashboard')
@section('title','Pengeluaran Kas')
@section('subtitle','Transparansi penggunaan kas kelompok & bukti nota (Hanya Baca)')
@section('content')
@php
    $rupiah=fn ($n)=>'Rp '.number_format($n,0,',','.');
    $period=\Illuminate\Support\Carbon::create($year,$month,1)->locale('id')->translatedFormat('F Y');
    $coverage=$count ? round($complete/$count*100).'%' : '—';
@endphp
<div class="grid grid-cols-2 gap-3 lg:grid-cols-3">
    <x-ui.dashboard-stat label="Saldo Kas Kelompok" :value="$rupiah($balance)" detail="Saldo kas saat ini" icon="wallet" tone="success"/>
    <x-ui.dashboard-stat :label="'Pengeluaran '.$period" :value="$rupiah($total)" :detail="$count ? $coverage.' ada nota' : 'Belum ada pengeluaran'" icon="expense"/>
    <div class="hidden lg:block"><x-ui.dashboard-stat label="Kelengkapan Nota" :value="$coverage" :detail="$complete.' dari '.$count.' pengeluaran memiliki nota'" icon="bill" tone="success"/></div>
</div>
<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <header class="hidden px-4 pt-4 lg:block"><h2 class="text-sm font-bold">Daftar Pengeluaran &amp; Bukti Nota</h2><p class="mt-1 text-xs text-slate-500">Penggunaan kas kelompok pada periode yang dipilih.</p></header>
    <x-ui.expense-filters route-name="anggota.pengeluaran.index" :month="$month" :year="$year" :q="$q" :category="$category"/>
    <x-ui.expense-list :expenses="$expenses" :filters="$filters" read-only/>
</section>
@if($selected)
    <x-ui.modal title="Bukti Nota Pengeluaran" :description="$selected->description" :close-url="route('anggota.pengeluaran.index',$filters)">
        <x-ui.expense-note :expense="$selected" :receipt="$selectedReceipt"/>
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="route('anggota.pengeluaran.index',$filters)" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
@endsection
