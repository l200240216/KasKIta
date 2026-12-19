@props(['expenses','filters','readOnly'=>false])
@php
    $rupiah=fn ($n)=>'Rp '.number_format($n,0,',','.');
    $dateLabel=fn ($date)=>$date->locale('id')->translatedFormat('d M Y');
    $noteRoute=$readOnly?'anggota.pengeluaran.show':'bendahara.pengeluaran.show';
@endphp
<div class="hidden overflow-x-auto md:block">
    <table class="w-full text-left text-xs">
        <thead class="bg-kas-surface-container text-slate-600"><tr>
            <th class="px-4 py-3 font-medium">Tanggal</th><th class="px-4 py-3 font-medium">Keterangan</th><th class="px-4 py-3 font-medium">Kategori</th><th class="px-4 py-3 text-right font-medium">Nominal</th><th class="px-4 py-3 font-medium">Bukti Nota</th>
            @unless($readOnly)
                <th class="px-4 py-3 text-right font-medium">Aksi</th>
            @endunless
        </tr></thead>
        <tbody>
            @forelse($expenses as $expense)
                <tr class="border-b border-kas-border last:border-0">
                    <td class="whitespace-nowrap px-4 py-3 text-slate-600">{{ $dateLabel($expense->spent_at) }}</td>
                    <td class="break-words px-4 py-3 font-medium">{{ $expense->description }}</td>
                    <td class="px-4 py-3"><span class="rounded-md bg-kas-surface-container px-2 py-1 text-slate-600">{{ $expense->category->label() }}</span></td>
                    <td @class(['whitespace-nowrap px-4 py-3 text-right font-medium','text-kas-error'=>!$readOnly])>{{ $rupiah($expense->amount) }}</td>
                    <td class="whitespace-nowrap px-4 py-3"><a href="{{ route($noteRoute,array_merge($filters,['expense'=>$expense])) }}" class="kas-mini-button !text-kas-primary"><x-ui.icon name="bill"/> Lihat Nota</a></td>
                    @unless($readOnly)
                        <td class="px-4 py-3"><x-ui.expense-actions :expense="$expense" :filters="$filters"/></td>
                    @endunless
                </tr>
            @empty
                <tr><td colspan="{{ $readOnly?5:6 }}" class="px-4 py-10 text-center text-sm text-slate-500">Tidak ada pengeluaran yang sesuai.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
<div class="space-y-3 bg-kas-background p-3 md:hidden">
    @forelse($expenses as $expense)
        <article class="rounded-xl border border-kas-border bg-white p-3 shadow-xs">
            <div class="flex items-center justify-between gap-2">
                <div class="min-w-0"><h3 class="break-words text-sm font-medium">{{ $expense->description }}</h3><p class="mt-1 text-xs text-slate-600">{{ $dateLabel($expense->spent_at) }} • {{ $rupiah($expense->amount) }}</p><p class="mt-1 text-xs text-slate-600">{{ $expense->category->label() }}</p></div>
                <a href="{{ route($noteRoute,array_merge($filters,['expense'=>$expense])) }}" class="kas-mini-button shrink-0 !text-kas-primary"><x-ui.icon name="bill"/> Nota</a>
            </div>
            @unless($readOnly)
                <div class="mt-3 border-t border-kas-border pt-2"><x-ui.expense-actions :expense="$expense" :filters="$filters"/></div>
            @endunless
        </article>
    @empty
        <p class="p-5 text-center text-sm text-slate-500">Tidak ada pengeluaran yang sesuai.</p>
    @endforelse
</div>
<x-ui.billing-pagination :items="$expenses" label="pengeluaran"/>
