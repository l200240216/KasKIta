<?php

namespace App\Policies;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class PaymentPolicy
{
    public function view(User $user, Payment $payment): Response
    {
        if ($user->role === Role::Bendahara) {
            return Response::allow();
        }

        return $user->role === Role::Anggota
            && $user->member()->where('members.id',$payment->bill->member_id)->where('status',MemberStatus::Aktif->value)->exists()
            ? Response::allow()
            : Response::denyAsNotFound();
    }
}
