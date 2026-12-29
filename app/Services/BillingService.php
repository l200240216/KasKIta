<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\PaymentAttempt;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

final class BillingService
{
    public function __construct(private CashService $cash, private AuditLogger $audit) {}

    public function publish(User $actor, array $data): BillingPeriod
    {
        $this->authorize($actor);

        return DB::transaction(function () use ($actor, $data): BillingPeriod {
            // Must precede every read used for billing decisions. Member and payment mutations use this same lock.
            $this->cash->acquireMutationLock();
            $month = (int) $data['month'];
            $year = (int) $data['year'];
            $amount = (int) $data['amount'];
            $due = $data['due_date'];
            $start = Carbon::create($year, $month, 1)->startOfDay();

            if ($start->lt(now()->startOfMonth())) {
                throw ValidationException::withMessages(['month'=>'Tagihan baru hanya dapat diterbitkan untuk bulan berjalan atau bulan mendatang.']);
            }
            $this->validateDueDate($start, $due, true);
            if (BillingPeriod::where('month', $month)->where('year', $year)->exists()) {
                throw ValidationException::withMessages(['month'=>'Periode tersebut sudah memiliki tagihan. Pilih periode lain.']);
            }

            $memberIds = $this->eligibleMembers()->orderBy('id')->lockForUpdate()->pluck('id')->map(fn ($id)=>(int) $id)->all();
            if ($memberIds === []) {
                throw ValidationException::withMessages(['period'=>'Tidak ada anggota aktif yang dapat ditagih.']);
            }

            $period = BillingPeriod::create([
                'month'=>$month, 'year'=>$year, 'amount'=>$amount,
                'due_date'=>$due, 'created_by'=>$actor->id,
            ]);

            foreach ($memberIds as $memberId) {
                Bill::create(['billing_period_id'=>$period->id,'member_id'=>$memberId,'amount'=>$amount]);
            }
            $this->audit->log($actor, 'created', 'billing_period', $period->id, null, $this->snapshot($period, $memberIds));

            return $period;
        }, 3);
    }

    public function update(User $actor, BillingPeriod $target, array $data): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor, $target, $data): void {
            $this->cash->acquireMutationLock();
            $period = BillingPeriod::query()->lockForUpdate()->findOrFail($target->id);
            $this->validateDueDate(Carbon::create($period->year,$period->month,1)->startOfDay(), $data['due_date'], false);
            $amount = (int) $data['amount'];
            $changesAmount = $amount !== $period->amount;

            if ($changesAmount && $this->hasEverPayment($period)) {
                throw ValidationException::withMessages(['amount'=>'Nominal periode dengan riwayat pembayaran atau QRIS tidak dapat diubah.']);
            }
            $memberIds = $period->bills()->orderBy('member_id')->pluck('member_id')->map(fn ($id)=>(int) $id)->all();
            $before = $this->snapshot($period, $memberIds);
            $period->update(['amount'=>$amount,'due_date'=>$data['due_date']]);
            if ($changesAmount) {
                $period->bills()->update(['amount'=>$amount]);
            }
            $after = $this->snapshot($period, $memberIds);
            if ($before !== $after) {
                $this->audit->log($actor, 'updated', 'billing_period', $period->id, $before, $after);
            }
        }, 3);
    }

    public function destroy(User $actor, BillingPeriod $target): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor, $target): void {
            $this->cash->acquireMutationLock();
            $period = BillingPeriod::query()->lockForUpdate()->findOrFail($target->id);
            if ($this->hasEverPayment($period)) {
                throw ValidationException::withMessages(['period'=>'Periode dengan riwayat pembayaran atau QRIS tidak dapat dihapus.']);
            }
            $memberIds = $period->bills()->orderBy('member_id')->pluck('member_id')->map(fn ($id)=>(int) $id)->all();
            // Required for MemberService's historical deletion guard, even after all bills are gone.
            $this->audit->log($actor, 'deleted', 'billing_period', $period->id, $this->snapshot($period, $memberIds), null);
            $period->bills()->delete();
            $period->delete();
        }, 3);
    }

    public function eligibleMembers(): Builder
    {
        return Member::query()->active()->whereHas('user', fn ($query)=>$query->where('role',Role::Anggota->value));
    }

    public function hasEverPayment(BillingPeriod $period): bool
    {
        if ($period->bills()->whereHas('payment')->exists() || PaymentAttempt::whereIn('bill_id', $period->bills()->select('id'))->exists()) {
            return true;
        }

        // Phase 6 must include billing_period_id in all payment audit snapshots, including deletions.
        return AuditLog::where('auditable_type','payment')
            ->where(function ($query) use ($period): void {
                $query->where('old_values->billing_period_id', $period->id)
                    ->orWhere('new_values->billing_period_id', $period->id);
            })->exists();
    }

    public function applyStatus(Builder $query, ?string $status): Builder
    {
        return match ($status) {
            'lunas' => $query->lunas(),
            'belum_lunas' => $query->belumLunas(),
            'menunggak' => $query->menunggak(),
            default => $query,
        };
    }

    private function validateDueDate(Carbon $start, string $due, bool $publishing): void
    {
        $date = Carbon::createFromFormat('!Y-m-d',$due);
        if ($date->lt($start)) {
            throw ValidationException::withMessages(['due_date'=>'Jatuh tempo tidak boleh sebelum awal bulan tagihan.']);
        }
        if ($publishing && $date->lt(today())) {
            throw ValidationException::withMessages(['due_date'=>'Jatuh tempo tagihan baru tidak boleh sebelum hari ini.']);
        }
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->role === Role::Bendahara,403);
    }

    private function snapshot(BillingPeriod $period, array $memberIds): array
    {
        return [
            'month'=>$period->month,'year'=>$period->year,'amount'=>$period->amount,
            'due_date'=>$period->due_date->toDateString(),'created_by'=>$period->created_by,
            'member_ids'=>$memberIds,
        ];
    }
}
