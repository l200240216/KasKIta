<?php

namespace App\Http\Requests\Members;

use App\Models\Member;
use Illuminate\Validation\Rule;

class UpdateMemberRequest extends MemberRequest
{
    public function rules(): array
    {
        /** @var Member $member */
        $member = $this->route('member');

        return array_merge($this->profileRules(), [
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')->ignore($member->user_id)],
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.anggota.show', ['member' => $this->route('member'), 'modal' => 'edit']);
    }
}
