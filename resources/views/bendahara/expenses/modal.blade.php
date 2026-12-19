@php
    $closeUrl=route('bendahara.pengeluaran.index',$filters);
@endphp
@if($modal==='create' || $modal==='edit')
    @php
        $editing=$modal==='edit';
        $action=$editing ? route('bendahara.pengeluaran.update',$selected) : route('bendahara.pengeluaran.store');
    @endphp
    <x-ui.modal :title="$editing?'Edit Pengeluaran Kas':'Tambah Pengeluaran Kas'" description="Lengkapi detail belanja & unggah bukti nota resmi." :close-url="$closeUrl">
        <form method="POST" action="{{ $action }}" enctype="multipart/form-data">
            @csrf
            @if($editing)
                @method('PUT')
            @endif
            <div class="space-y-4 px-5 py-4">
                <div class="grid grid-cols-2 gap-3">
                    <x-ui.input name="spent_at" label="Tanggal" type="date" :value="$editing?$selected->spent_at->toDateString():today()->toDateString()" min="2000-01-01" :max="today()->toDateString()" required/>
                    <div class="min-w-0">
                        <label for="category" class="mb-1.5 block text-sm font-semibold">Kategori</label>
                        <select id="category" name="category" class="kas-field" required>
                            @foreach(\App\Enums\ExpenseCategory::cases() as $c)
                                <option value="{{ $c->value }}" @selected(old('category',$editing?$selected->category->value:'konsumsi')===$c->value)>{{ $c->label() }}</option>
                            @endforeach
                        </select>
                        @error('category')<p role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
                    </div>
                </div>
                <x-ui.input name="description" label="Keterangan Pengeluaran" placeholder="Contoh: Air mineral rapat bulanan" :value="$editing?$selected->description:''" maxlength="255" required/>
                <x-ui.input name="amount" label="Nominal (Rp)" type="number" placeholder="100000" :value="$editing?$selected->amount:''" min="1" max="1000000000" step="1" required/>
                <p class="text-xs text-slate-500">Saldo tersedia: Rp {{ number_format($balance+($editing?$selected->amount:0),0,',','.') }}</p>
                <div>
                    <label for="receipt" class="mb-1.5 block text-sm font-semibold">Unggah Bukti Nota</label>
                    @if($editing && $selectedReceipt)
                        <p class="mb-2 break-all text-xs text-kas-primary">Nota saat ini: {{ $selected->receipt_original_name }}. Kosongkan untuk tetap memakai nota tersebut.</p>
                    @elseif($editing)
                        <p class="mb-2 text-xs text-kas-error">Nota lama tidak tersedia. Unggah file pengganti.</p>
                    @endif
                    <label for="receipt" class="flex cursor-pointer flex-col items-center gap-1 rounded-lg border border-dashed border-kas-border bg-kas-background p-4 text-center hover:bg-kas-surface-container">
                        <x-ui.icon name="bill" class="!size-6 text-kas-primary"/>
                        <span class="text-sm font-semibold">Pilih file JPG, PNG, atau PDF</span>
                        <span class="text-xs text-slate-500">Ukuran maksimal 2 MB</span>
                        <span data-receipt-name role="status" aria-live="polite" class="max-w-full break-all text-xs text-kas-primary"></span>
                        <input type="file" id="receipt" name="receipt" data-receipt-input @error('receipt') aria-invalid="true" aria-describedby="receipt-error" @enderror accept="image/jpeg,image/png,application/pdf,.jpg,.jpeg,.png,.pdf" class="w-full max-w-full text-xs file:mr-2 file:rounded-md file:border-0 file:bg-kas-primary-container file:px-2 file:py-1 file:text-kas-primary" @if(!$editing || !$selectedReceipt) required @endif>
                    </label>
                    @error('receipt')<p id="receipt-error" role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
                </div>
                <details class="rounded-lg border border-kas-border p-3" @if(old('vendor_name',$editing?$selected->vendor_name:null)||old('invoice_number',$editing?$selected->invoice_number:null)||$errors->has('vendor_name')||$errors->has('invoice_number')) open @endif>
                    <summary class="cursor-pointer text-xs font-semibold text-slate-600">Informasi nota (opsional)</summary>
                    <div class="mt-3 space-y-3">
                        <x-ui.input name="vendor_name" label="Nama penjual / vendor" :value="$editing?$selected->vendor_name:''" maxlength="150"/>
                        <x-ui.input name="invoice_number" label="Nomor nota / invoice" :value="$editing?$selected->invoice_number:''" maxlength="60"/>
                    </div>
                </details>
            </div>
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit">Simpan</x-ui.button>
            </footer>
        </form>
    </x-ui.modal>
@elseif($modal==='delete')
    <x-ui.modal title="Hapus Pengeluaran Kas?" :close-url="$closeUrl">
        <div class="px-5 py-4 text-sm leading-relaxed text-slate-600">
            <p>Pengeluaran <strong>{{ $selected->description }}</strong> sebesar <strong>Rp {{ number_format($selected->amount,0,',','.') }}</strong> akan dihapus. Saldo kas akan disesuaikan.</p>
            <p class="mt-2 text-xs">Riwayat audit dan file nota historis tetap tersimpan.</p>
        </div>
        <form method="POST" action="{{ route('bendahara.pengeluaran.destroy',$selected) }}" class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
            @csrf
            @method('DELETE')
            <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
            <x-ui.button type="submit" variant="danger">Hapus</x-ui.button>
        </form>
    </x-ui.modal>
@elseif($modal==='receipt')
    <x-ui.modal title="Bukti Nota Pengeluaran" :description="$selected->description" :close-url="$closeUrl">
        <x-ui.expense-note :expense="$selected" :receipt="$selectedReceipt"/>
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
