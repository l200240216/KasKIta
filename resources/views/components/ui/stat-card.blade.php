@props(['label', 'value', 'detail' => null])
<x-ui.card>
    <div class="text-xs font-medium text-slate-600">{{ $label }}</div>
    <div class="mt-2 break-words text-xl font-bold tracking-tight text-slate-900 sm:text-2xl">{{ $value }}</div>
    @if($detail)<div class="mt-1 text-xs text-kas-outline">{{ $detail }}</div>@endif
</x-ui.card>
