@extends('layouts.dashboard')
@section('title', 'Data Anggota')
@section('subtitle', 'Kelola daftar anggota kelompok & akun akses masing-masing')
@section('mobile-subtitle', $active.' aktif • '.$inactive.' nonaktif')
@section('header-actions')
    <x-ui.button :href="route('bendahara.anggota.index', array_merge($returnFilters, ['modal' => 'add']))" class="!px-3 !text-xs"><x-ui.icon name="user-plus" /> Tambah</x-ui.button>
@endsection
@section('content')
<div class="hidden items-center justify-between gap-4 lg:flex">
    <div><h2 class="text-xl font-bold tracking-tight">Daftar Anggota Kelompok</h2><p class="mt-1 text-xs text-slate-600">Tambah anggota baru beserta akun login atau perbarui status keaktifan anggota.</p></div>
    <x-ui.button :href="route('bendahara.anggota.index', array_merge($returnFilters, ['modal' => 'add']))"><x-ui.icon name="user-plus" /> Tambah Anggota</x-ui.button>
</div>
@if(session('success'))
    <div role="status" class="mb-3 rounded-lg border border-emerald-100 bg-kas-primary-container px-4 py-3 text-sm text-kas-primary lg:mt-4"><x-ui.icon name="check" class="mr-1 inline-block"/> {{ session('success') }}</div>
@endif

<div class="grid grid-cols-3 gap-2.5 lg:mt-5 lg:gap-3">
    @foreach([['Total Anggota','Total',$total,'Seluruh anggota terdaftar','users'],['Anggota Aktif','Aktif',$active,'Dikenakan tagihan iuran bulanan','user-plus'],['Anggota Nonaktif','Nonaktif',$inactive,'Dikecualikan dari tagihan baru','users']] as [$title,$short,$count,$detail,$icon])
        <div class="kas-dashboard-card !p-3 text-center lg:!p-4 lg:text-left">
            <div class="flex items-start justify-center gap-1 lg:justify-between">
                <p class="text-xs font-medium text-slate-600"><span class="lg:hidden">{{ $short }}</span><span class="hidden lg:inline">{{ $title }}</span></p>
                <span @class(['hidden size-8 shrink-0 place-items-center rounded-md lg:grid', 'bg-kas-primary-container text-kas-primary' => $short === 'Aktif', 'bg-kas-surface-container text-slate-600' => $short !== 'Aktif'])><x-ui.icon :name="$icon"/></span>
            </div>
            <p @class(['mt-1 text-lg font-bold tracking-tight lg:mt-2 lg:text-2xl', 'text-kas-primary' => $short === 'Aktif'])>{{ $count }}<span class="hidden lg:inline"> Anggota</span></p>
            <p class="mt-1 hidden text-xs text-slate-500 lg:block">{{ $detail }}</p>
        </div>
    @endforeach
</div>

<section class="mt-4 overflow-hidden rounded-xl border border-kas-border bg-white shadow-xs">
    <form method="GET" action="{{ route('bendahara.anggota.index') }}" class="grid gap-2 border-b border-kas-border p-3 md:flex md:flex-wrap md:items-center">
        <label for="member-q" class="sr-only">Cari anggota</label>
        <div class="relative min-w-0 md:w-64">
            <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/>
            <input id="member-q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Cari nama atau email anggota..." class="kas-field !pl-10">
        </div>
        <div class="relative">
            <label for="member-status" class="sr-only">Status keanggotaan</label>
            <select name="status" id="member-status" class="kas-field appearance-none !pr-9">
                <option value="" @selected($status === null)>Semua Status Keanggotaan</option>
                <option value="aktif" @selected($status === 'aktif')>Aktif</option>
                <option value="nonaktif" @selected($status === 'nonaktif')>Nonaktif</option>
            </select>
            <x-ui.icon name="chevron-down" class="pointer-events-none absolute right-3 top-1/2 -translate-y-1/2 text-slate-500"/>
        </div>
        <div class="flex items-center gap-2">
            <x-ui.button type="submit" variant="secondary" class="!px-3 !text-xs">Cari</x-ui.button>
            @if($q !== '' || $status !== null)
                <a href="{{ route('bendahara.anggota.index') }}" class="text-xs font-medium text-kas-primary hover:underline">Reset</a>
            @endif
        </div>
        <p class="ml-auto hidden text-xs text-slate-500 xl:block">Setiap anggota memiliki akun login peran Anggota</p>
    </form>

    <div class="hidden overflow-x-auto md:block">
        <table class="w-full text-left text-xs">
            <thead class="bg-kas-surface-container text-slate-600">
                <tr>
                    <th class="px-4 py-3 font-medium">Nama Anggota</th>
                    <th class="px-4 py-3 font-medium">Email Akun</th>
                    <th class="px-4 py-3 font-medium whitespace-nowrap">No. Telepon</th>
                    <th class="px-4 py-3 font-medium">Bergabung</th>
                    <th class="px-4 py-3 font-medium">Status</th>
                    <th class="px-4 py-3 text-right font-medium">Aksi</th>
                </tr>
            </thead>
            <tbody>
                @forelse($members as $member)
                    <tr class="border-b border-kas-border last:border-0">
                        <td class="px-4 py-3 font-semibold">{{ $member->user->name }}</td>
                        <td class="max-w-52 break-all px-4 py-3 text-slate-600">{{ $member->user->email }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $member->phone ?: '—' }}</td>
                        <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $member->joined_at->locale('id')->translatedFormat('d M Y') }}</td>
                        <td class="px-4 py-3">
                            <a href="{{ route('bendahara.anggota.show', array_merge($returnFilters, ['member'=>$member, 'modal'=>'status'])) }}" title="Ubah status">
                                <x-ui.badge :status="$member->status->value">{{ $member->status === \App\Enums\MemberStatus::Aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                            </a>
                        </td>
                        <td class="px-4 py-3"><x-ui.member-actions :member="$member" :filters="$returnFilters"/></td>
                    </tr>
                @empty
                    <tr><td colspan="6" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada anggota yang sesuai.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>

    <div class="space-y-3 bg-kas-background p-3 md:hidden">
        @forelse($members as $member)
            <article class="rounded-xl border border-kas-border bg-white p-3 shadow-xs">
                <div class="flex items-start justify-between gap-2">
                    <div class="min-w-0">
                        <h3 class="break-words text-sm font-bold">{{ $member->user->name }}</h3>
                        <p class="mt-0.5 break-all text-xs text-slate-600">{{ $member->user->email }}</p>
                        <p class="mt-0.5 text-xs text-slate-600">{{ $member->phone ?: '—' }} • Gabung {{ $member->joined_at->locale('id')->translatedFormat('d M Y') }}</p>
                    </div>
                    <a href="{{ route('bendahara.anggota.show', array_merge($returnFilters, ['member'=>$member, 'modal'=>'status'])) }}" title="Ubah status" class="shrink-0"><x-ui.badge :status="$member->status->value">{{ $member->status === \App\Enums\MemberStatus::Aktif ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></a>
                </div>
                <div class="mt-3 border-t border-kas-border pt-3"><x-ui.member-actions :member="$member" :filters="$returnFilters"/></div>
            </article>
        @empty
            <p class="p-5 text-center text-sm text-slate-500">Tidak ada anggota yang sesuai.</p>
        @endforelse
    </div>

    <footer class="flex flex-wrap items-center justify-between gap-2 border-t border-kas-border px-4 py-3">
        <p class="text-xs text-slate-600">Menampilkan {{ $members->firstItem() ?? 0 }}–{{ $members->lastItem() ?? 0 }} dari {{ $members->total() }} anggota</p>
        <nav class="flex items-center gap-1.5" aria-label="Paginasi anggota">
            @if($members->onFirstPage())
                <span class="kas-mini-button opacity-50" aria-disabled="true">Sebelumnya</span>
            @else
                <a class="kas-mini-button" href="{{ $members->previousPageUrl() }}">Sebelumnya</a>
            @endif
            @if($members->hasMorePages())
                <a class="kas-mini-button" href="{{ $members->nextPageUrl() }}">Berikutnya</a>
            @else
                <span class="kas-mini-button opacity-50" aria-disabled="true">Berikutnya</span>
            @endif
        </nav>
    </footer>
</section>

@if($modal)
    @include('bendahara.members.modal')
@endif
@endsection
