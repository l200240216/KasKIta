@props(['items', 'label' => 'tagihan'])
<footer class="flex flex-wrap items-center justify-between gap-2 border-t border-kas-border px-4 py-3">
    <p class="text-xs text-slate-600">Menampilkan {{ $items->firstItem() ?? 0 }}–{{ $items->lastItem() ?? 0 }} dari {{ $items->total() }} {{ $label }}</p>
    <nav class="flex items-center gap-1.5" aria-label="Paginasi">
        @if($items->onFirstPage())
            <span class="kas-mini-button opacity-50" aria-disabled="true">Sebelumnya</span>
        @else
            <a class="kas-mini-button" href="{{ $items->previousPageUrl() }}">Sebelumnya</a>
        @endif
        @if($items->hasMorePages())
            <a class="kas-mini-button" href="{{ $items->nextPageUrl() }}">Berikutnya</a>
        @else
            <span class="kas-mini-button opacity-50" aria-disabled="true">Berikutnya</span>
        @endif
    </nav>
</footer>
