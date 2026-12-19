@props(['expense','filters'])
<div class="flex items-center justify-end gap-1">
    <a class="kas-mini-button" href="{{ route('bendahara.pengeluaran.show',array_merge($filters,['expense'=>$expense,'modal'=>'edit'])) }}">Edit</a>
    <a class="kas-mini-button !text-kas-error" aria-label="Hapus {{ $expense->description }}" href="{{ route('bendahara.pengeluaran.show',array_merge($filters,['expense'=>$expense,'modal'=>'delete'])) }}"><x-ui.icon name="trash"/></a>
</div>
