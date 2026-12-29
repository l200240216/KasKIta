@php
    $closeUrl=route('bendahara.pembayaran.index',$filters);
@endphp
@if($modal==='create' || $modal==='edit')
    @php
        $editing=$modal==='edit';
        $action=$editing ? route('bendahara.pembayaran.update',$selected) : route('bendahara.pembayaran.store');
        $chosen=(int)old('bill_id',$selectedBillId);
        $chosenBill=$unpaid->firstWhere('id',$chosen);
    @endphp
    <x-ui.modal :title="$editing ? 'Edit Pembayaran Iuran' : 'Catat Pembayaran Iuran'" :description="$editing ? 'Koreksi tanggal dan metode; nominal dan referensi tetap.' : 'Nominal otomatis sesuai tagihan belum lunas.'" :close-url="$closeUrl">
        <form method="POST" action="{{ $action }}">
            @csrf
            @if($editing)
                @method('PUT')
            @endif
            <div class="space-y-4 px-5 py-4">
                @error('payment')<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-kas-error">{{ $message }}</p>@enderror
                @if($editing)
                    <div class="rounded-lg border border-kas-border bg-kas-background p-3 text-sm"><p class="font-semibold">{{ $selected->bill->member->user->name }}</p><p class="mt-1 text-xs text-slate-600">{{ $monthLabel($selected->bill->billingPeriod) }}</p><p class="mt-1 break-all font-mono text-xs">{{ $selected->reference_code }}</p></div>
                @else
                    <div>
                        <label for="bill-choice" class="mb-1.5 block text-sm font-semibold">Pilih Tagihan Anggota</label>
                        <select id="bill-choice" name="bill_id" data-payment-bill class="kas-field" required>
                            <option value="">Pilih tagihan belum lunas</option>
                            @foreach($unpaid as $bill)
                                <option value="{{ $bill->id }}" data-amount="{{ $rupiah($bill->amount) }}" @selected($chosen===$bill->id)>{{ $bill->member->user->name }} — {{ $monthLabel($bill->billingPeriod) }} ({{ $bill->status->label() }})</option>
                            @endforeach
                        </select>
                        @error('bill_id')<p role="alert" class="mt-1.5 text-xs text-kas-error">{{ $message }}</p>@enderror
                        @if($unpaid->isEmpty())
                            <p class="mt-1 text-xs text-slate-500">Tidak ada tagihan belum lunas.</p>
                        @elseif($chosen && !$chosenBill)
                            <p class="mt-1 text-xs text-kas-warning">Tagihan yang dipilih sudah tidak tersedia. Pilih tagihan lain.</p>
                        @endif
                    </div>
                @endif
                <div>
                    <label for="payment-amount" class="mb-1.5 block text-sm font-semibold">Nominal Pembayaran (Otomatis)</label>
                    <input id="payment-amount" data-payment-amount type="text" class="kas-field !bg-kas-surface-container" value="{{ $editing ? $rupiah($selected->amount) : ($chosenBill ? $rupiah($chosenBill->amount) : '—') }}" readonly>
                    <noscript><p class="mt-1 text-xs text-slate-500">Nominal ditentukan otomatis oleh tagihan saat penyimpanan.</p></noscript>
                </div>
                <x-ui.input name="paid_at" label="Tanggal Pembayaran" type="date" :value="$editing ? $selected->paid_at->toDateString() : today()->toDateString()" :max="today()->toDateString()" min="2000-01-01" required/>
                <div>
                    <label for="method" class="mb-1.5 block text-sm font-semibold">Metode Pembayaran</label>
                    <select name="method" id="method" class="kas-field" required>
                        @foreach(\App\Enums\PaymentMethod::manualCases() as $m)
                            <option value="{{ $m->value }}" @selected(old('method',$editing ? $selected->method->value : 'transfer_bank')===$m->value)>{{ $m->label() }}</option>
                        @endforeach
                    </select>
                    @error('method')<p role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
                </div>
            </div>
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit" :disabled="!$editing && $unpaid->isEmpty()">Simpan</x-ui.button>
            </footer>
        </form>
    </x-ui.modal>
@elseif($modal==='delete')
    <x-ui.modal title="Hapus Pembayaran Iuran?" :close-url="$closeUrl">
        <div class="px-5 py-4 text-sm leading-relaxed text-slate-600">
            <p>Pembayaran <strong>{{ $selected->bill->member->user->name }}</strong> sebesar <strong>{{ $rupiah($selected->amount) }}</strong> akan dihapus. Status tagihan kembali belum lunas atau menunggak; saldo kas disesuaikan.</p>
            <p class="mt-2 text-xs">Riwayat audit tetap tersimpan. Penghapusan ditolak jika membuat saldo negatif.</p>
            @error('payment')<p role="alert" class="mt-2 font-medium text-kas-error">{{ $message }}</p>@enderror
        </div>
        <form method="POST" action="{{ route('bendahara.pembayaran.destroy',$selected) }}" class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
            @csrf
            @method('DELETE')
            <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
            <x-ui.button type="submit" variant="danger">Hapus</x-ui.button>
        </form>
    </x-ui.modal>
@elseif($modal==='receipt')
    <x-ui.modal title="Bukti Pembayaran Iuran" :description="$selected->reference_code" :close-url="$closeUrl">
        <x-ui.payment-receipt :payment="$selected"/>
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
