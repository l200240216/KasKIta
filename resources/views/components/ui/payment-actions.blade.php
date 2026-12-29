@props(['payment','filters'=>[]])
<div class="flex flex-wrap items-center justify-end gap-1.5">
    <a href="{{ route('bendahara.pembayaran.show',array_merge($filters,['payment'=>$payment,'modal'=>'receipt'])) }}" class="kas-mini-button !text-kas-primary">Bukti</a>
    @if($payment->method !== \App\Enums\PaymentMethod::Qris)
    <a href="{{ route('bendahara.pembayaran.show',array_merge($filters,['payment'=>$payment,'modal'=>'edit'])) }}" class="kas-mini-button">Edit</a>
    <a href="{{ route('bendahara.pembayaran.show',array_merge($filters,['payment'=>$payment,'modal'=>'delete'])) }}" class="kas-mini-button !text-kas-error" aria-label="Hapus pembayaran {{ $payment->reference_code }}"><x-ui.icon name="trash"/></a>
    @endif
</div>
