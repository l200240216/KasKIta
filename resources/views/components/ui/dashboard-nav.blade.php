@props(['items', 'mobile' => false, 'unpaidCount' => 0])
@foreach($items as $item)
    @php
        [$routeName, $icon, $title, $short] = $item;
        $available = \Illuminate\Support\Facades\Route::has($routeName);
        $selected = request()->routeIs($routeName) || (str_ends_with($routeName, '.index') && request()->routeIs(substr($routeName, 0, -6).'.*'));
        $style = $mobile
            ? 'kas-mobile-link flex min-h-14 flex-1 flex-col items-center justify-center gap-1 px-1 text-[10px] leading-tight'
            : 'kas-nav-item';
    @endphp
    @if($available)
        <a href="{{ route($routeName) }}" @if($selected) aria-current="page" @endif
           @class([$style, 'kas-nav-active' => $selected, 'hover:bg-slate-50 text-slate-600' => !$selected])>
            <x-ui.icon :name="$icon" /> <span>{{ $mobile ? $short : $title }}</span>
            @if($routeName==='bendahara.tagihan.index' && $unpaidCount>0 && !$mobile)
                <span class="ml-auto rounded-full bg-kas-error px-1.5 py-0.5 text-[10px] font-semibold text-white" title="{{ $unpaidCount }} tagihan belum lunas semua periode"><span class="sr-only">Tagihan belum lunas: </span>{{ $unpaidCount>99?'99+':$unpaidCount }}</span>
            @endif
        </a>
    @else
        <span aria-disabled="true" title="Tersedia pada fase berikutnya" @class([$style, 'cursor-not-allowed text-slate-400'])>
            <x-ui.icon :name="$icon" /> <span>{{ $mobile ? $short : $title }}</span><span class="sr-only">— belum tersedia</span>
        </span>
    @endif
@endforeach
