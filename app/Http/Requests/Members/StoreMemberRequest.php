<?php

namespace App\Http\Requests\Members;

use Closure;
use Illuminate\Validation\Rule;

class StoreMemberRequest extends MemberRequest
{
    public function rules(): array
    {
        return array_merge($this->profileRules(), [
            'email' => ['required', 'string', 'email', 'max:150', Rule::unique('users', 'email')],
            'password' => ['bail', 'required', 'string', 'min:8', 'max:72', 'confirmed', function (string $attribute, mixed $value, Closure $fail): void {
                if (strlen($value) > 72 || str_contains($value, "\0")) {
                    $fail('Kata sandi tidak boleh mengandung karakter null atau lebih dari 72 byte.');
                }
            }],
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.anggota.index', ['modal' => 'add']);
    }
}
