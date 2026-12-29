@props(['payment'])
@php
    $period=$payment->bill->billingPeriod;
    $monthLabel=\Illuminate\Support\Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
    $dateLabel=$payment->paid_at->locale('id')->translatedFormat('d M Y');
    $rupiah='Rp '.number_format($payment->amount,0,',','.');
    $qris = $payment->method === \App\Enums\PaymentMethod::Qris;
@endphp
<div class="px-5 py-4">
    <div class="space-y-3 rounded-lg border border-kas-border bg-kas-background p-4 font-mono text-xs leading-relaxed">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-kas-border pb-3"><strong>KasKita • Kuitansi</strong><span class="font-semibold text-kas-primary">LUNAS</span></div>
        @if($qris)
            <p class="rounded-md bg-amber-50 p-2 font-sans font-medium text-amber-900">Kuitansi simulasi Sandbox — bukan bukti perpindahan dana riil.</p>
        @endif
        <dl class="space-y-3">
            @foreach([['Nama Anggota',$payment->bill->member->user->name],['Periode',$monthLabel],['Tanggal',$dateLabel],['Metode',$payment->method->label()],['Pencatat',$qris ? 'Otomatis (Midtrans Sandbox)' : $payment->recorder->name]] as [$label,$value])
                <div class="flex justify-between gap-3"><dt class="text-slate-600">{{ $label }}</dt><dd class="max-w-[65%] break-words text-right font-medium">{{ $value }}</dd></div>
            @endforeach
            <div class="flex justify-between gap-3 border-t border-kas-border pt-3 font-bold"><dt>Total</dt><dd>{{ $rupiah }}</dd></div>
        </dl>
    </div>
</div>
