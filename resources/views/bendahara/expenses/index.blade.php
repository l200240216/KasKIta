@extends('layouts.dashboard')
@section('title','Pengeluaran')
@section('subtitle','Catat pengeluaran kas kelompok beserta bukti nota resmi')
@section('mobile-subtitle','Total periode: Rp '.number_format($total,0,',','.'))
@section('header-actions')
    <x-ui.button :href="route('bendahara.pengeluaran.index',array_merge($filters,['modal'=>'create']))" class="!px-3 !text-xs"><x-ui.icon name="plus"/> Catat</x-ui.button>
@endsection
@section('content')
<div class="flex items-start justify-between gap-4">
    <div><h2 class="hidden text-xl font-bold tracking-tight lg:block">Daftar Pengeluaran Kas</h2><p class="text-xs leading-relaxed text-slate-600">Bukti nota pengeluaran tersimpan rapi dan dapat dilihat seluruh anggota untuk transparansi.</p></div>
    <div class="hidden shrink-0 lg:block"><x-ui.button :href="route('bendahara.pengeluaran.index',array_merge($filters,['modal'=>'create']))"><x-ui.icon name="plus"/> Tambah Pengeluaran</x-ui.button></div>
</div>
@if(session('success'))
    <p role="status" class="mt-3 rounded-lg bg-kas-primary-container px-4 py-3 text-sm text-kas-primary">{{ session('success') }}</p>
@endif
<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <x-ui.expense-filters route-name="bendahara.pengeluaran.index" :month="$month" :year="$year" :q="$q" :category="$category" :total="$total"/>
    <x-ui.expense-list :expenses="$expenses" :filters="$filters"/>
</section>
@if($modal)
    @include('bendahara.expenses.modal')
@endif
@endsection
