@props(['status' => 'default'])
@php
    $colors = match ($status) {
        'lunas', 'aktif', 'success' => 'bg-kas-primary-container text-kas-primary',
        'belum_lunas', 'warning' => 'bg-amber-50 text-kas-warning',
        'menunggak', 'error' => 'bg-red-50 text-kas-error',
        default => 'bg-kas-surface-container text-kas-outline',
    };
@endphp
<span {{ $attributes->class(['inline-flex items-center gap-1.5 rounded-full px-2.5 py-1 text-xs font-semibold', $colors]) }}>
    <span class="size-1.5 shrink-0 rounded-full bg-current" aria-hidden="true"></span>{{ $slot }}
</span>
