@php
    $state = $attempt?->status->value;
    $diagnostic = $attempt && is_string($attempt->review_reason) && preg_match('/^(?:charge|status)_(?:http|code)_[45][0-9]{2}$/D',$attempt->review_reason) ? $attempt->review_reason : null;
    $canRecover = $state === 'unknown' && $attempt->review_reason === 'order_not_found' && ! $bill->payment;
    $closed = in_array($state, ['expired','cancelled','failed'], true);
    $inProgress = in_array($state, ['creating','pending','unknown'], true);
    $qr = $state === 'pending' && ! $bill->payment && \App\Services\Qris\MidtransSandboxClient::isSandboxQrUrl($attempt->qr_url)
        ? $attempt->qr_url : null;
    $statusText = match ($state) {
        'creating' => 'Menyiapkan transaksi',
        'pending' => 'Menunggu pembayaran',
        'unknown' => $canRecover ? 'Order belum ditemukan di Midtrans' : 'Status belum dapat dipastikan',
        'settled' => 'Pembayaran terverifikasi',
        'expired' => 'QRIS kedaluwarsa',
        'cancelled' => 'Pembayaran dibatalkan',
        'failed' => 'Pembayaran gagal',
        'needs_review' => 'Perlu diperiksa Bendahara',
        default => 'Belum ada transaksi QRIS',
    };
    $tone = match ($state) {
        'settled' => 'success',
        'expired','cancelled','failed','needs_review' => 'error',
        default => 'warning',
    };
@endphp
<section aria-labelledby="qris-panel-title" class="border-t border-kas-border px-5 py-4 space-y-3">
    @error('bill')
        <p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-kas-error">{{ $message }}</p>
    @enderror
    <div class="flex flex-wrap items-start justify-between gap-2">
        <div class="min-w-0">
            <h3 id="qris-panel-title" class="flex items-center gap-2 text-sm font-bold"><x-ui.icon name="qris" class="text-kas-primary"/> Pembayaran QRIS</h3>
            <p class="mt-1 text-xs leading-relaxed text-slate-600">Bayar penuh melalui Midtrans Sandbox.</p>
        </div>
        <span class="rounded-md bg-amber-50 px-2 py-1 text-[11px] font-semibold text-amber-900">Simulasi</span>
    </div>
    @if($attempt)
        <div class="flex flex-col gap-2 rounded-lg border border-kas-border bg-kas-background p-3">
            <div class="flex flex-wrap items-center justify-between gap-2">
                <span class="text-xs text-slate-600">Status transaksi QRIS</span>
                <x-ui.badge :status="$tone">{{ $statusText }}</x-ui.badge>
            </div>
            <div class="flex flex-wrap items-center justify-between gap-2 text-xs">
                <span class="text-slate-600">Nominal</span>
                <strong>Rp {{ number_format($attempt->amount,0,',','.') }}</strong>
            </div>
            <div class="text-xs leading-relaxed">
                <p class="text-slate-600">Order ID</p>
                <p class="mt-1 break-all font-mono">{{ $attempt->order_id }}</p>
            </div>
            @if($diagnostic && $state === 'unknown')
                <p class="text-[11px] text-slate-600">Kode diagnostik: <span class="font-mono">{{ $diagnostic }}</span></p>
            @endif
            @if($attempt->verified_at)
                <p class="text-[11px] text-slate-600">Terakhir diverifikasi {{ $attempt->verified_at->timezone('Asia/Jakarta')->format('d/m/Y H:i') }} WIB</p>
            @endif
        </div>
    @endif
    @if($state === 'needs_review')
        <p role="alert" class="rounded-lg border border-red-200 bg-red-50 p-3 text-xs leading-relaxed text-kas-error">
            Transaksi ini dikunci untuk pemeriksaan. Jangan bayar ulang atau meminta Bendahara mencatat pembayaran manual sampai transaksi direkonsiliasi.
        </p>
    @elseif($state === 'settled' && $bill->payment)
        <div role="status" class="rounded-lg bg-kas-primary-container p-3 text-sm font-medium text-kas-primary">
            <p class="flex items-center gap-2"><x-ui.icon name="check"/> Pembayaran QRIS berhasil</p>
            <p class="mt-1 text-xs font-normal leading-relaxed">Tagihan lunas dan kas simulasi telah diperbarui secara otomatis. Kuitansi tersedia pada detail iuran di atas.</p>
        </div>
    @elseif($bill->payment)
        <p role="status" class="rounded-lg bg-kas-background p-3 text-xs text-slate-600">Tagihan sudah tercatat lunas. Jangan melakukan pembayaran lagi.</p>
    @elseif($inProgress)
        @if($qr)
            <div class="mx-auto max-w-[270px] rounded-xl border border-kas-border bg-white p-3 text-center">
                <img src="{{ $qr }}" alt="Kode QRIS Sandbox untuk pembayaran simulasi iuran" width="240" height="240"
                    class="mx-auto aspect-square h-auto w-full object-contain" referrerpolicy="no-referrer">
                <p class="mt-2 text-[11px] font-medium text-slate-600">QRIS dinamis • Sandbox</p>
            </div>
            <div class="space-y-2">
                <label for="qris-image-url" class="block text-xs font-semibold">URL gambar QRIS (untuk simulator)</label>
                <div class="flex flex-wrap items-center gap-2">
                    <input id="qris-image-url" readonly value="{{ $qr }}" class="kas-field min-w-0 flex-1 !text-xs" aria-describedby="qris-copy-hint">
                    <x-ui.button type="button" variant="secondary" data-qris-copy hidden class="!min-h-9 !px-3 !py-1.5 !text-xs">Salin URL</x-ui.button>
                </div>
                <p id="qris-copy-hint" data-qris-copy-status role="status" class="text-[11px] leading-relaxed text-slate-500">Salin URL gambar di atas, bukan Order ID.</p>
                <a href="https://simulator.sandbox.midtrans.com/v2/qris/index" target="_blank" rel="noopener noreferrer"
                    class="kas-button inline-flex w-full items-center justify-center gap-2 rounded-lg border border-kas-border bg-white px-3 py-2.5 text-sm font-semibold text-kas-primary">
                    Buka Simulator Midtrans <x-ui.icon name="arrow"/>
                </a>
                <p class="text-xs leading-relaxed text-slate-600">Tempel URL ke simulator, pindai dan selesaikan simulasi pembayaran. Kembali ke KasKita dan cek status. Jangan gunakan aplikasi bank atau e-wallet asli.</p>
            </div>
        @elseif($canRecover)
            <div role="status" class="rounded-lg bg-amber-50 p-3 text-xs leading-relaxed text-amber-900">
                Midtrans belum menemukan order ini. Pulihkan QRIS dengan Order ID dan nominal yang sama. Sistem memeriksa kembali status sebelum mengirim ulang permintaan.
            </div>
            <form action="{{ route('anggota.qris.recover',$attempt) }}" method="POST" data-qris-form>
                @csrf
                <x-ui.button type="submit" class="w-full"><x-ui.icon name="qris"/> Pulihkan QRIS</x-ui.button>
            </form>
        @else
            <p role="status" class="rounded-lg bg-amber-50 p-3 text-xs leading-relaxed text-amber-900">
                QR belum tersedia atau status Midtrans belum pasti. Cek transaksi yang sama; jangan membuat order atau pembayaran lain.
            </p>
        @endif
        <form action="{{ route('anggota.qris.refresh',$attempt) }}" method="POST" data-qris-form>
            @csrf
            <x-ui.button type="submit" class="w-full"><x-ui.icon name="history"/> Cek Status Pembayaran</x-ui.button>
        </form>
    @elseif($state === 'settled')
        <p role="alert" class="rounded-lg bg-red-50 p-3 text-xs leading-relaxed text-kas-error">Data pembayaran perlu diperiksa Bendahara. Jangan bayar ulang.</p>
    @elseif($bill->amount > 0 && ($closed || ! $attempt))
        @if($closed)
            <p class="text-xs leading-relaxed text-slate-600">Midtrans telah mengonfirmasi transaksi sebelumnya ditutup. Anda dapat membuat QRIS baru untuk tagihan ini.</p>
        @else
            <p class="text-xs leading-relaxed text-slate-600">Buat QRIS untuk nominal tagihan ini, Rp {{ number_format($bill->amount,0,',','.') }}. Tidak ada uang sungguhan yang ditransfer.</p>
        @endif
        <form action="{{ route('anggota.qris.create',$bill) }}" method="POST" data-qris-form>
            @csrf
            <x-ui.button type="submit" class="w-full"><x-ui.icon name="qris"/> {{ $closed ? 'Buat QRIS Baru' : 'Bayar dengan QRIS' }}</x-ui.button>
        </form>
    @else
        <p class="text-xs leading-relaxed text-slate-600">Pembayaran QRIS belum tersedia untuk tagihan ini. Hubungi Bendahara.</p>
    @endif
</section>
