<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\User;

final class AccountAccess
{
    public function allows(User $user): bool
    {
        return match ($user->role) {
            Role::Bendahara => true,
            Role::Anggota => $user->member()
                ->where('status', MemberStatus::Aktif->value)->exists(),
            default => false,
        };
    }

    public function dashboardRoute(User $user): string
    {
        return match ($user->role) {
            Role::Bendahara => 'bendahara.dashboard',
            Role::Anggota => 'anggota.dashboard',
            default => abort(403),
        };
    }
}
