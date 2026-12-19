<?php

namespace App\Http\Requests\Members;

use Illuminate\Validation\Rule;

class UpdateMemberStatusRequest extends MemberRequest
{
    public function rules(): array
    {
        return ['status' => ['required', Rule::in(['aktif', 'nonaktif'])]];
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.anggota.show', ['member' => $this->route('member'), 'modal' => 'status']);
    }
}
