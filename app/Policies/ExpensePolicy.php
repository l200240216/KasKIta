<?php

namespace App\Policies;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class ExpensePolicy
{
    public function view(User $user,Expense $expense): Response
    {
        if ($user->role===Role::Bendahara || ($user->role===Role::Anggota
            && $user->member()->where('status',MemberStatus::Aktif->value)->exists())) {
            return Response::allow();
        }
        return Response::denyAsNotFound();
    }
}
