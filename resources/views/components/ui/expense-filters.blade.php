@props(['routeName','month','year','q','category','total'=>null])
<form method="GET" action="{{ route($routeName) }}" class="grid gap-2 border-b border-kas-border p-3 md:flex md:flex-wrap md:items-center">
    <div class="relative md:w-56">
        <label for="expense-q" class="sr-only">Cari keterangan pengeluaran</label>
        <x-ui.icon name="search" class="pointer-events-none absolute left-3 top-1/2 -translate-y-1/2 text-slate-400"/>
        <input id="expense-q" type="search" name="q" value="{{ $q }}" maxlength="100" placeholder="Cari keterangan pengeluaran..." class="kas-field !pl-10">
    </div>
    <label for="expense-category" class="sr-only">Kategori</label>
    <select id="expense-category" name="category" class="kas-field md:w-auto">
        <option value="">Semua Kategori</option>
        @foreach(\App\Enums\ExpenseCategory::cases() as $c)
            <option value="{{ $c->value }}" @selected($category===$c->value)>{{ $c->label() }}</option>
        @endforeach
    </select>
    <div class="flex items-center gap-2">
        <label for="expense-month" class="sr-only">Bulan transaksi</label>
        <select id="expense-month" name="bulan" class="kas-field min-w-0 flex-1 md:w-auto">
            @for($i=1;$i<=12;$i++)
                <option value="{{ $i }}" @selected($i===$month)>{{ \Illuminate\Support\Carbon::create(2000,$i,1)->locale('id')->translatedFormat('F') }}</option>
            @endfor
        </select>
        <label for="expense-year" class="sr-only">Tahun transaksi</label>
        <input id="expense-year" name="tahun" type="number" min="2000" max="2100" class="kas-field !w-24" value="{{ $year }}" required>
    </div>
    <x-ui.button type="submit" variant="secondary" class="!text-xs">Tampilkan</x-ui.button>
    @if($q!=='' || $category!==null)
        <a href="{{ route($routeName,['bulan'=>$month,'tahun'=>$year]) }}" class="text-xs font-semibold text-kas-primary">Reset</a>
    @endif
    @if($total!==null)
        <p class="ml-auto text-xs text-slate-600">Total periode: <strong class="text-slate-900">Rp {{ number_format($total,0,',','.') }}</strong></p>
    @endif
</form>
