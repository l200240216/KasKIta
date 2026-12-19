@props(['label', 'value', 'detail' => null, 'icon' => 'wallet', 'tone' => 'neutral'])
<div class="kas-stat kas-dashboard-card flex flex-col justify-between gap-3">
    <div class="flex items-start justify-between gap-1">
        <span class="kas-stat-label text-xs font-medium text-slate-600">{{ $label }}</span>
        <span @class(['kas-stat-icon grid size-8 shrink-0 place-items-center rounded-md', 'bg-kas-primary-container text-kas-primary' => $tone === 'success', 'bg-red-50 text-kas-error' => $tone === 'error', 'bg-kas-surface-container text-slate-600' => $tone === 'neutral'])><x-ui.icon :name="$icon"/></span>
    </div>
    <div>
        <div class="kas-amount">{{ $value }}</div>
        @if($detail)<p class="mt-1 text-xs leading-relaxed text-slate-500">{{ $detail }}</p>@endif
    </div>
</div>
