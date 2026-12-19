@props(['title', 'description' => null, 'closeUrl'])
<div data-kas-modal-backdrop class="fixed inset-0 z-40 bg-slate-900/40" aria-hidden="true"></div>
<dialog open data-kas-modal class="kas-modal" aria-labelledby="kas-modal-title" @if($description) aria-describedby="kas-modal-description" @endif>
    <header class="flex items-start justify-between gap-3 border-b border-kas-border px-5 py-4">
        <div class="min-w-0">
            <h2 class="text-base font-bold tracking-tight" id="kas-modal-title">{{ $title }}</h2>
            @if($description)
                <p class="mt-1 text-sm leading-relaxed text-slate-600" id="kas-modal-description">{{ $description }}</p>
            @endif
        </div>
        <a href="{{ $closeUrl }}" data-kas-modal-close aria-label="Tutup dialog" class="shrink-0 rounded-lg p-1.5 text-slate-600 hover:bg-kas-surface-container"><x-ui.icon name="close"/></a>
    </header>
    {{ $slot }}
</dialog>
