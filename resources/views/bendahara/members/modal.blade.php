@php
    $closeUrl = route('bendahara.anggota.index', $returnFilters);
    $activeStatus = $selected?->status === \App\Enums\MemberStatus::Aktif;
@endphp
@if($modal === 'add' || $modal === 'edit')
    @php
        $editing = $modal === 'edit';
        $action = $editing ? route('bendahara.anggota.update', $selected) : route('bendahara.anggota.store');
    @endphp
    <x-ui.modal :title="$editing ? 'Edit Data Anggota' : 'Tambah Anggota Baru'" :description="$editing ? 'Perbarui informasi dan email akun anggota.' : 'Sekaligus buat akun login peran Anggota.'" :close-url="$closeUrl">
        <form method="POST" action="{{ $action }}">
            @csrf
            @if($editing)
                @method('PUT')
            @endif
            <div class="space-y-4 px-5 py-4">
                <x-ui.input name="name" label="Nama Lengkap" :value="$editing ? $selected->user->name : null" placeholder="Contoh: Rina Marlina" required maxlength="100" autofocus/>
                <x-ui.input name="phone" label="No. Telepon" :value="$editing ? $selected->phone : null" type="tel" placeholder="0812-xxxx-xxxx" maxlength="20"/>
                <x-ui.input name="email" label="Email Akun Login" :value="$editing ? $selected->user->email : null" type="email" placeholder="nama@kaskita.id" required maxlength="150" autocomplete="off"/>
                @unless($editing)
                    <x-ui.input name="password" label="Kata Sandi Awal" type="password" placeholder="Minimal 8 karakter" required minlength="8" maxlength="72" autocomplete="new-password"/>
                    <x-ui.input name="password_confirmation" label="Konfirmasi Kata Sandi" type="password" placeholder="Ulangi kata sandi" required minlength="8" maxlength="72" autocomplete="new-password"/>
                @endunless
                @if($editing)
                    <div class="rounded-lg border border-kas-border bg-kas-background px-3 py-3 text-sm">
                        <div class="flex items-center justify-between gap-2">
                            <div><p class="font-medium">Status keanggotaan</p><p class="mt-1 text-xs text-slate-500">{{ $activeStatus ? 'Akun dapat masuk' : 'Akun tidak dapat masuk' }}</p></div>
                            <x-ui.badge :status="$selected->status->value">{{ $activeStatus ? 'Aktif' : 'Nonaktif' }}</x-ui.badge>
                        </div>
                        <a class="mt-2 inline-block text-xs font-semibold text-kas-primary hover:underline" href="{{ route('bendahara.anggota.show', array_merge($returnFilters, ['member'=>$selected, 'modal'=>'status'])) }}">Ubah status keanggotaan</a>
                    </div>
                @endif
            </div>
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit">Simpan</x-ui.button>
            </footer>
        </form>
    </x-ui.modal>
@elseif($modal === 'detail')
    <x-ui.modal title="Detail Anggota" description="Informasi akun dan keanggotaan." :close-url="$closeUrl">
        <div class="space-y-3 px-5 py-4 text-sm">
            @foreach([['Nama Lengkap',$selected->user->name],['Email Akun',$selected->user->email],['No. Telepon',$selected->phone ?: '—'],['Bergabung',$selected->joined_at->locale('id')->translatedFormat('d M Y')]] as [$label,$value])
                <div class="border-b border-kas-border pb-3"><p class="text-xs text-slate-500">{{ $label }}</p><p class="mt-1 break-words font-medium">{{ $value }}</p></div>
            @endforeach
            <div class="flex items-center justify-between gap-3">
                <div><p class="text-xs text-slate-500">Status Keanggotaan</p><x-ui.badge :status="$selected->status->value" class="mt-1">{{ $activeStatus ? 'Aktif' : 'Nonaktif' }}</x-ui.badge></div>
                <x-ui.button :href="route('bendahara.anggota.show', array_merge($returnFilters,['member'=>$selected,'modal'=>'status']))" variant="secondary" class="!text-xs">Ubah Status</x-ui.button>
            </div>
        </div>
        <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
            <x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button>
            <x-ui.button :href="route('bendahara.anggota.show', array_merge($returnFilters,['member'=>$selected,'modal'=>'edit']))">Edit</x-ui.button>
        </footer>
    </x-ui.modal>
@elseif($modal === 'status')
    <x-ui.modal :title="$activeStatus ? 'Nonaktifkan Anggota?' : 'Aktifkan Anggota?'" :close-url="$closeUrl">
        <form method="POST" action="{{ route('bendahara.anggota.status', $selected) }}">
            @csrf
            @method('PATCH')
            <input type="hidden" name="status" value="{{ $activeStatus ? 'nonaktif' : 'aktif' }}">
            <div class="px-5 py-4 text-sm leading-relaxed text-slate-600">
                <p>
                    @if($activeStatus)
                        Akun <strong class="text-slate-900">{{ $selected->user->name }}</strong> tidak dapat masuk dan tidak menerima tagihan baru. Riwayat tagihan serta pembayaran tetap tersimpan.
                    @else
                        Akun <strong class="text-slate-900">{{ $selected->user->name }}</strong> dapat kembali masuk dan menerima tagihan periode berikutnya.
                    @endif
                </p>
                @error('status')<p role="alert" class="mt-2 text-kas-error">{{ $message }}</p>@enderror
            </div>
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit" :variant="$activeStatus ? 'danger' : 'primary'">{{ $activeStatus ? 'Nonaktifkan' : 'Aktifkan' }}</x-ui.button>
            </footer>
        </form>
    </x-ui.modal>
@elseif($modal === 'delete')
    <x-ui.modal title="Hapus Data Anggota?" :close-url="$closeUrl">
        <div class="px-5 py-4 text-sm leading-relaxed text-slate-600">
            @if($hasHistory)
                <p>Anggota <strong class="text-slate-900">{{ $selected->user->name }}</strong> memiliki riwayat tagihan dan tidak dapat dihapus permanen. Nonaktifkan akun agar riwayat tersimpan.</p>
            @else
                <p>Akun dan data keanggotaan <strong class="text-slate-900">{{ $selected->user->name }}</strong> akan dihapus permanen.</p>
            @endif
            @error('delete')<p role="alert" class="mt-2 font-medium text-kas-error">{{ $message }}</p>@enderror
        </div>
        @if($hasHistory)
            <footer class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                <x-ui.button :href="$closeUrl" variant="secondary">Tutup</x-ui.button>
                @if($activeStatus)
                    <x-ui.button :href="route('bendahara.anggota.show', array_merge($returnFilters,['member'=>$selected,'modal'=>'status']))">Nonaktifkan</x-ui.button>
                @else
                    <span class="inline-flex items-center justify-center rounded-lg bg-kas-surface-container p-2 text-xs font-semibold text-slate-500">Sudah Nonaktif</span>
                @endif
            </footer>
        @else
            <form method="POST" action="{{ route('bendahara.anggota.destroy', $selected) }}" class="grid grid-cols-2 gap-2 border-t border-kas-border p-4">
                @csrf
                @method('DELETE')
                <x-ui.button :href="$closeUrl" variant="secondary">Batal</x-ui.button>
                <x-ui.button type="submit" variant="danger">Hapus</x-ui.button>
            </form>
        @endif
    </x-ui.modal>
@endif
