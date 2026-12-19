<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use LogicException;

class CashService
{
    /**
     * Inclusive calendar days, implemented as [start, next day).
     * A DATE or a legacy SQLite datetime on the final day must be included.
     * Only internal, known transaction date columns are accepted.
     */
    public function filterDates(Builder $query, string $column, ?string $from, ?string $to): Builder
    {
        if (!in_array($column, ['paid_at', 'spent_at'], true)) {
            throw new LogicException('Kolom tanggal transaksi tidak valid.');
        }
        if ($from !== null) { $query->where($column, '>=', $from); }
        if ($to !== null) {
            $endExclusive = Carbon::createFromFormat('!Y-m-d', $to)->addDay()->toDateString();
            $query->where($column, '<', $endExclusive);
        }
        return $query;
    }

    public function totalIncome(?string $from = null, ?string $to = null): int
    {
        return (int) $this->filterDates(Payment::query(), 'paid_at', $from, $to)->sum('amount');
    }

    public function totalExpense(?string $from = null, ?string $to = null): int
    {
        return (int) $this->filterDates(Expense::query(), 'spent_at', $from, $to)->sum('amount');
    }

    public function balance(?string $asOf = null): int { return $this->totalIncome(null, $asOf) - $this->totalExpense(null, $asOf); }

    public function openingBalance(int $month, int $year): int
    {
        return $this->balance(Carbon::create($year, $month, 1)->subDay()->toDateString());
    }

    public function unpaidTotal(): int { return (int) Bill::query()->doesntHave('payment')->sum('amount'); }
    public function unpaidCount(): int { return Bill::query()->doesntHave('payment')->count(); }
    public function overdueTotal(): int { return (int) Bill::query()->menunggak()->sum('amount'); }

    /** @return array{lunas:int, belum_lunas:int, menunggak:int, total:int} */
    public function statusCounts(BillingPeriod $period): array
    {
        $base = Bill::query()->where('billing_period_id', $period->id);
        return [
            'lunas' => (clone $base)->lunas()->count(),
            'belum_lunas' => (clone $base)->belumLunas()->count(),
            'menunggak' => (clone $base)->menunggak()->count(),
            'total' => $base->count(),
        ];
    }

    /**
     * Call first within a DB transaction in every future service that changes cash.
     * MVP has one non-deletable Treasurer account; do not expand roles without redesigning this lock.
     */
    public function acquireMutationLock(): void
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Lock kas harus berada dalam database transaction.');
        }

        $guard = User::query()->where('role', Role::Bendahara->value)->orderBy('id')->lockForUpdate()->first();
        if ($guard === null) { throw new LogicException('Akun Bendahara belum tersedia.'); }
    }
}
