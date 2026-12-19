@props(['expense','receipt'])
<div class="space-y-3 px-4 py-4">
    <div class="rounded-lg border border-kas-border bg-kas-background p-3 font-mono text-xs">
        <div class="flex flex-wrap items-start justify-between gap-2 border-b border-kas-border pb-3">
            <strong class="break-words">{{ $expense->vendor_name ?: 'KasKita • Nota' }}</strong>
            <span class="break-all text-slate-600">{{ $expense->invoice_number ?: 'Nota #'.$expense->id }}</span>
        </div>
        <dl class="space-y-3 pt-3">
            <div class="flex justify-between gap-3"><dt class="text-slate-600">Kategori</dt><dd>{{ $expense->category->label() }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-600">Tanggal</dt><dd>{{ $expense->spent_at->locale('id')->translatedFormat('d M Y') }}</dd></div>
            <div class="flex justify-between gap-3"><dt class="text-slate-600">Total Dibayar</dt><dd class="font-bold">Rp {{ number_format($expense->amount,0,',','.') }}</dd></div>
            <div class="flex justify-between gap-3 border-t border-kas-border pt-3"><dt class="text-slate-600">Status Arsip</dt><dd @class(['text-right','text-kas-primary'=>$receipt,'text-kas-error'=>!$receipt])>{{ $receipt?'Tersimpan':'Tidak tersedia' }}</dd></div>
        </dl>
    </div>
    @if($receipt)
        <div class="overflow-hidden rounded-lg border border-kas-border">
            @if($receipt['mime']==='application/pdf')
                <iframe src="{{ route('nota.show',$expense) }}" title="Pratinjau PDF nota pengeluaran" class="h-64 w-full bg-kas-background"></iframe>
            @else
                <img src="{{ route('nota.show',$expense) }}" alt="Bukti nota {{ $expense->description }}" class="max-h-80 w-full object-contain bg-kas-background">
            @endif
        </div>
        <div class="flex flex-wrap items-center justify-between gap-2">
            <span class="min-w-0 break-all text-xs text-slate-500">{{ $expense->receipt_original_name }}</span>
            <a href="{{ route('nota.show',$expense) }}" target="_blank" rel="noopener noreferrer" class="kas-mini-button !text-kas-primary"><x-ui.icon name="bill"/> Buka file nota</a>
        </div>
    @else
        <p role="status" class="rounded-lg bg-red-50 p-3 text-sm text-kas-error">Bukti nota tidak ditemukan atau format file tidak valid. Hubungi Bendahara.</p>
    @endif
</div>
