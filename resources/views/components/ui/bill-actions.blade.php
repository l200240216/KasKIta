@props(['bill', 'filters' => []])
<div class="flex flex-wrap items-center justify-end gap-1.5">
    <a href="{{ route('bendahara.tagihan.show', array_merge($filters,['bill'=>$bill])) }}" class="kas-mini-button">Detail</a>
    @if(!$bill->payment)
        @if(\Illuminate\Support\Facades\Route::has('bendahara.pembayaran.index'))
            <a href="{{ route('bendahara.pembayaran.index',['modal'=>'create','bill_id'=>$bill->id]) }}" class="kas-mini-button !border-kas-primary !bg-kas-primary !text-white">Catat Bayar</a>
        @else
            <span class="kas-mini-button opacity-50" aria-disabled="true" title="Tersedia saat modul pembayaran selesai">Catat Bayar</span>
        @endif
    @endif
</div>
