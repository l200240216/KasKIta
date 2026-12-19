@props(['href' => null, 'variant' => 'primary', 'type' => 'button'])
@php
    $base = 'kas-button inline-flex min-h-10 items-center justify-center gap-2 rounded-lg px-4 py-2.5 text-sm font-semibold transition focus-visible:ring-2 focus-visible:ring-kas-primary focus-visible:ring-offset-2';
    $style = match($variant) {
        'secondary' => 'border border-kas-border bg-white text-slate-800 hover:bg-slate-50',
        'danger' => 'bg-kas-error text-white hover:bg-red-700',
        default => 'bg-kas-primary text-white hover:bg-emerald-800',
    };
@endphp
@if($href)
    <a href="{{ $href }}" {{ $attributes->class([$base, $style]) }}>{{ $slot }}</a>
@else
    <button type="{{ $type }}" {{ $attributes->class([$base, $style]) }}>{{ $slot }}</button>
@endif
