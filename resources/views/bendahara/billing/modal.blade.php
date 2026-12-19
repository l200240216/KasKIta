@php
    $closeUrl = route('bendahara.tagihan.index',$filters);
@endphp
@if($modal === 'create' || $modal === 'edit')
    @php
        $editing = $modal === 'edit';
        $default = now()->startOfMonth();
        if ($period && $period->month === $default->month && $period->year === $default->year) {
            $default->addMonth();
        }
        $action = $editing ? route('bendahara.periode.update',$period) : route('bendahara.periode.store');
    @endphp
    <x-ui.modal :title="$editing ? 'Edit Periode Tagihan' : 'Buat Tagihan Bulanan'" :description="$editing ? 'Perbarui nominal dan batas waktu sesuai riwayat pembayaran.' : 'Diterbitkan untuk '.$eligible.' anggota aktif.'" :close-url="$closeUrl">
        <form method="POST" action="{{ $action }}">
            @csrf
            @if($editing)
                @method('PUT')
            @endif
            <div class="space-y-4 px-5 py-4">
                @error('period')<p role="alert" class="rounded-lg bg-red-50 p-3 text-sm text-kas-error">{{ $message }}</p>@enderror
                @if($editing)
                    <div class="rounded-lg border border-kas-border bg-kas-background p-3 text-sm"><span class="text-slate-600">Periode</span><p class="mt-1 font-semibold">{{ $monthLabel($period->month,$period->year) }}</p></div>
                @else
                    <div class="grid grid-cols-2 gap-3">
                        <div>
                            <label for="create-month" class="mb-1.5 block text-sm font-semibold">Bulan</label>
                            <select name="month" id="create-month" class="kas-field" required>
                                @for($m=1;$m<=12;$m++)
                                    <option value="{{ $m }}" @selected((int)old('month',$default->month) === $m)>{{ \Illuminate\Support\Carbon::create(2000,$m,1)->locale('id')->translatedFormat('F') }}</option>
                                @endfor
                            </select>
                            @error('month')<p role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
                        </div>
                        <x-ui.input name="year" label="Tahun" type="number" :value="$default->year" min="2000" max="2100" required/>
                    </div>
                @endif
                @if($editing && $locked)
                    <div>
                        <label for="amount" class="mb-1.5 block text-sm font-semibold">Nominal Iuran (Rp)</label>
                        <input id="amount" name="amount" type="number" value="{{ $period->amount }}" class="kas-field bg-kas-surface-container" readonly required>
                        @error('amount')<p role="alert" class="mt-1 text-xs text-kas-error">{{ $message }}</p>@enderror
                    </div>
                    <p class="text-xs text-slate-500">Nominal dikunci karena periode pernah memiliki pembayaran.</p>
                @else
                    <x-ui.input name="amount" label="Nominal Iuran (Rp)" type="number" :value="$editing ? $period->amount : null" placeholder="150000" min="1" max="1000000000" step="1" required/>
                @endif
                <x-ui.input name="due_date" label="Batas Waktu Pembayaran" type="date" :value="$editing ? $period->due_date->toDateString() : $default->copy()->endOfMonth()->toDateString()" required/>
                @if(!$editing)
                    <p class="text-xs leading-relaxed text-slate-500">Pilih bulan berjalan atau bulan mendatang. Tagihan diterbitkan sekali untuk seluruh anggota aktif tanpa cicilan.</p>
                @endif
            </div>
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit">{{ $editing ? 'Simpan' : 'Terbitkan' }}</x-ui.button>
            </footer>
        </form>
    </x-ui.modal>
@elseif($modal === 'delete')
    <x-ui.modal title="Hapus Periode Tagihan?" :close-url="$closeUrl">
        <div class="px-5 py-4 text-sm leading-relaxed text-slate-600">
            @if($locked)
                <p>Periode <strong>{{ $monthLabel($period->month,$period->year) }}</strong> pernah memiliki pembayaran. Periode dan tagihannya tidak dapat dihapus.</p>
            @else
                <p>Periode <strong>{{ $monthLabel($period->month,$period->year) }}</strong> dan {{ $counts['total'] }} tagihan tanpa pembayaran akan dihapus. Riwayat audit tetap tersimpan.</p>
            @endif
            @error('period')<p role="alert" class="mt-2 font-medium text-kas-error">{{ $message }}</p>@enderror
        </div>
        @if($locked)
            <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button></footer>
        @else
            <form method="POST" action="{{ route('bendahara.periode.destroy',$period) }}" class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                @csrf
                @method('DELETE')
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit" variant="danger">Hapus</x-ui.button>
            </form>
        @endif
    </x-ui.modal>
@elseif($modal === 'detail')
    <x-ui.modal title="Detail Tagihan Iuran" :description="$selected->member->user->name" :close-url="$closeUrl">
        <x-ui.bill-detail :bill="$selected" :show-member="true"/>
        <footer class="border-t border-kas-border p-4 text-right"><x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button></footer>
    </x-ui.modal>
@endif
