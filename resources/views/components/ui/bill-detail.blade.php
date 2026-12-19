@props(['bill', 'showMember' => false])
@php
    $period = $bill->billingPeriod;
    $monthLabel = \Illuminate\Support\Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
    $dateLabel = fn ($date) => $date->locale('id')->translatedFormat('d M Y');
    $rupiah = fn ($amount) => 'Rp '.number_format($amount,0,',','.');
@endphp
<div class="space-y-3 px-5 py-4 text-sm">
    @if($showMember)
        <div class="border-b border-kas-border pb-3"><p class="text-xs text-slate-500">Nama Anggota</p><p class="mt-1 font-medium">{{ $bill->member->user->name }}</p></div>
    @endif
    @foreach([['Periode Tagihan',$monthLabel],['Nominal Iuran',$rupiah($bill->amount)],['Jatuh Tempo',$dateLabel($period->due_date)]] as [$label,$value])
        <div class="flex items-center justify-between gap-3 border-b border-kas-border pb-3"><span class="text-slate-600">{{ $label }}</span><span class="font-semibold">{{ $value }}</span></div>
    @endforeach
    <div class="flex items-center justify-between gap-3"><span class="text-slate-600">Status</span><x-ui.badge :status="$bill->status->value">{{ $bill->status->label() }}</x-ui.badge></div>
    @if($bill->payment)
        <div class="rounded-lg border border-kas-border bg-kas-background p-3">
            <p class="mb-2 font-semibold text-kas-primary">Pembayaran Penuh</p>
            <dl class="space-y-2 text-xs">
                <div class="flex justify-between gap-2"><dt>Tanggal Pembayaran</dt><dd>{{ $dateLabel($bill->payment->paid_at) }}</dd></div>
                <div class="flex justify-between gap-2"><dt>Metode</dt><dd>{{ $bill->payment->method === \App\Enums\PaymentMethod::TransferBank ? 'Transfer Bank' : 'Tunai' }}</dd></div>
                <div class="flex justify-between gap-2"><dt>Nominal</dt><dd class="font-semibold">{{ $rupiah($bill->payment->amount) }}</dd></div>
                <div class="flex justify-between gap-2"><dt>Referensi</dt><dd class="break-all font-mono">{{ $bill->payment->reference_code }}</dd></div>
            </dl>
            <a href="{{ route('kuitansi.show',$bill->payment) }}" class="kas-mini-button mt-3 !text-kas-primary"><x-ui.icon name="bill"/> Lihat Bukti</a>
        </div>
    @else
        <p class="rounded-lg bg-kas-background p-3 text-xs leading-relaxed text-slate-600">Pembayaran iuran dilakukan sekaligus sesuai nominal tagihan, tanpa cicilan.</p>
    @endif
</div>
