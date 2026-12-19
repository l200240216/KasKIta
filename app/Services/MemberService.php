<?php

namespace App\Services;

use App\Enums\MemberStatus;
use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Member;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class MemberService
{
    public function __construct(private CashService $cash, private AuditLogger $audit) {}

    public function create(User $actor, array $data): Member
    {
        $this->authorizeActor($actor);

        return DB::transaction(function () use ($actor, $data): Member {
            // Serializes member lifecycle with future billing generation.
            $this->cash->acquireMutationLock();
            $this->ensureEmailAvailable($data['email']);

            $user = User::create([
                'name' => $data['name'], 'email' => $data['email'],
                'password' => $data['password'], 'role' => Role::Anggota,
            ]);
            $member = Member::create([
                'user_id' => $user->id, 'phone' => $data['phone'] ?? null,
                'joined_at' => today()->toDateString(), 'status' => MemberStatus::Aktif,
            ]);
            $member->setRelation('user', $user);

            $this->audit->log($actor, 'created', 'member', $member->id, null, $this->snapshot($member));

            return $member;
        }, 3);
    }

    public function update(User $actor, Member $target, array $data): void
    {
        $this->authorizeActor($actor);

        DB::transaction(function () use ($actor, $target, $data): void {
            $this->cash->acquireMutationLock();
            $member = $this->lockedMember($target);
            $this->ensureEmailAvailable($data['email'], $member->user_id);
            $before = $this->snapshot($member);

            $member->user->update(['name' => $data['name'], 'email' => $data['email']]);
            $member->update(['phone' => $data['phone'] ?? null]);

            $after = $this->snapshot($member);
            if ($before !== $after) {
                $this->audit->log($actor, 'updated', 'member', $member->id, $before, $after);
            }
        }, 3);
    }

    public function changeStatus(User $actor, Member $target, MemberStatus $status): void
    {
        $this->authorizeActor($actor);

        DB::transaction(function () use ($actor, $target, $status): void {
            $this->cash->acquireMutationLock();
            $member = $this->lockedMember($target);

            if ($member->status === $status) {
                return;
            }

            $before = $this->snapshot($member);
            $member->update(['status' => $status]);
            $this->audit->log($actor, 'updated', 'member', $member->id, $before, $this->snapshot($member));
        }, 3);
    }

    public function destroy(User $actor, Member $target): void
    {
        $this->authorizeActor($actor);

        DB::transaction(function () use ($actor, $target): void {
            $this->cash->acquireMutationLock();
            $member = $this->lockedMember($target);
            if ($this->hasFinancialHistory($member)) {
                throw ValidationException::withMessages([
                    'delete' => 'Anggota memiliki riwayat tagihan. Nonaktifkan akun agar riwayat keuangan tetap tersimpan.',
                ]);
            }

            $this->audit->log($actor, 'deleted', 'member', $member->id, $this->snapshot($member), null);
            $user = $member->user;
            $member->delete();
            $user->delete();
        }, 3);
    }

    public function hasFinancialHistory(Member $member): bool
    {
        // A deleted billing period must record all its member IDs in the audit snapshot.
        return $member->bills()->exists() || AuditLog::where('auditable_type', 'billing_period')
            ->where(function ($query) use ($member): void {
                $query->whereJsonContains('old_values->member_ids', (int) $member->id)
                    ->orWhereJsonContains('new_values->member_ids', (int) $member->id);
            })->exists();
    }

    private function authorizeActor(User $actor): void
    {
        abort_unless($actor->role === Role::Bendahara, 403);
    }

    private function lockedMember(Member $target): Member
    {
        $member = Member::query()->lockForUpdate()->findOrFail($target->id);
        $user = User::query()->lockForUpdate()->findOrFail($member->user_id);
        abort_unless($user->role === Role::Anggota, 404);
        $member->setRelation('user', $user);

        return $member;
    }

    private function ensureEmailAvailable(string $email, ?int $except = null): void
    {
        $query = User::query()->whereRaw('LOWER(email) = ?', [$email]);
        if ($except !== null) {
            $query->where('id', '!=', $except);
        }
        if ($query->exists()) {
            throw ValidationException::withMessages(['email' => 'Email tersebut sudah digunakan.']);
        }
    }

    private function snapshot(Member $member): array
    {
        // Explicit allowlist: never write password hashes or session tokens to audit.
        return [
            'user_id' => $member->user_id,
            'name' => $member->user->name,
            'email' => $member->user->email,
            'phone' => $member->phone,
            'joined_at' => $member->joined_at->toDateString(),
            'status' => $member->status->value,
        ];
    }
}
