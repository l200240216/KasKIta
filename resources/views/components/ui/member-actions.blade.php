@props(['member', 'filters' => []])
<div class="flex flex-wrap items-center justify-end gap-1.5">
    <a href="{{ route('bendahara.anggota.show', array_merge($filters, ['member' => $member, 'modal' => 'detail'])) }}" class="kas-mini-button">Detail</a>
    <a href="{{ route('bendahara.anggota.show', array_merge($filters, ['member' => $member, 'modal' => 'edit'])) }}" class="kas-mini-button">Edit</a>
    <a href="{{ route('bendahara.anggota.show', array_merge($filters, ['member' => $member, 'modal' => 'delete'])) }}" class="kas-mini-button !text-kas-error" aria-label="Hapus {{ $member->user->name }}" title="Hapus anggota"><x-ui.icon name="trash" /></a>
</div>
