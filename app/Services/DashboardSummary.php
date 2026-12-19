<?php

namespace App\Services;

use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Models\Expense;
use App\Models\Member;
use App\Models\Payment;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class DashboardSummary
{
    public function __construct(private CashService $cash, private ReceiptStorage $receipts) {}

    public function bendahara(Carbon $periodDate): array
    {
        // Aggregate all dashboard queries in one read transaction. The default MySQL
        // REPEATABLE READ isolation gives a consistent database snapshot.
        return DB::transaction(function () use ($periodDate): array {
            $from = $periodDate->copy()->startOfMonth()->toDateString();
            $to = $periodDate->copy()->endOfMonth()->toDateString();
            $period = BillingPeriod::where('month', $periodDate->month)->where('year', $periodDate->year)->first();
            $counts = $period ? $this->cash->statusCounts($period) : ['lunas'=>0, 'belum_lunas'=>0, 'menunggak'=>0, 'total'=>0];

            $payments = $this->cash->filterDates(Payment::query(), 'paid_at', $from, $to)
                ->with('bill.member.user', 'bill.billingPeriod')->orderByDesc('paid_at')->orderByDesc('id')->limit(5)->get()
                ->map(fn (Payment $payment) => [
                    'id' => $payment->id, 'date' => $payment->paid_at,
                    'title' => 'Iuran '.$this->periodLabel($payment->bill->billingPeriod).' — '.$payment->bill->member->user->name,
                    'detail' => $payment->method->label().' • Pembayaran Penuh', 'amount' => $payment->amount, 'income' => true,
                ]);
            $expenses = $this->cash->filterDates(Expense::query(), 'spent_at', $from, $to)->orderByDesc('spent_at')->orderByDesc('id')->limit(5)->get()
                ->map(fn (Expense $expense) => [
                    'id' => $expense->id, 'date' => $expense->spent_at, 'title' => $expense->description,
                    'detail' => 'Pengeluaran • '.($this->receipts->info($expense->receipt_path) ? 'Nota Terlampir' : 'Nota tidak tersedia'),
                    'amount' => $expense->amount, 'income' => false,
                ]);

            $unpaid = Bill::query()->doesntHave('payment')->with('billingPeriod', 'member.user', 'payment')
                ->join('billing_periods', 'billing_periods.id', '=', 'bills.billing_period_id')
                ->orderBy('billing_periods.due_date')->orderBy('bills.id')->select('bills.*')->limit(5)->get();

            // Sort by effective date, then deterministic type/ID for entries on the same day.
            $transactions = collect($payments->all())->merge($expenses->all())
                ->sortByDesc(fn ($row) => sprintf('%s-%d-%020d', $row['date']->format('Y-m-d'), $row['income'] ? 1 : 0, $row['id']))
                ->take(5)->values();

            return [
                'period' => $period, 'periodDate' => $periodDate, 'counts' => $counts,
                'activeMembers' => Member::active()->count(),
                'balance' => $this->cash->balance(), 'income' => $this->cash->totalIncome($from, $to),
                'expense' => $this->cash->totalExpense($from, $to),
                'incomeCount' => $this->cash->filterDates(Payment::query(), 'paid_at', $from, $to)->count(),
                'expenseCount' => $this->cash->filterDates(Expense::query(), 'spent_at', $from, $to)->count(),
                'unpaidTotal' => $this->cash->unpaidTotal(), 'overdueTotal' => $this->cash->overdueTotal(),
                'unpaidCount' => $this->cash->unpaidCount(),
                'unpaid' => $unpaid, 'transactions' => $transactions,
            ];
        });
    }

    public function anggota(Member $member): array
    {
        return DB::transaction(function () use ($member): array {
            $current = now();
            $bill = $member->bills()->with('payment', 'billingPeriod')->whereHas('billingPeriod', fn ($q) =>
                $q->where('month', $current->month)->where('year', $current->year))->first();
            $expenses = Expense::orderByDesc('spent_at')->orderByDesc('id')->limit(3)->get();

            return [
                'balance' => $this->cash->balance(),
                'bill' => $bill,
                'personalOverdue' => (int) $member->bills()->menunggak()->sum('amount'),
                'history' => Payment::whereHas('bill', fn ($q) => $q->where('member_id', $member->id))
                    ->with('bill.billingPeriod')->orderByDesc('paid_at')->orderByDesc('id')->limit(3)->get(),
                'expenses' => $expenses,
                'receiptAvailable' => $expenses->mapWithKeys(fn (Expense $expense) => [
                    $expense->id => $this->receipts->info($expense->receipt_path) !== null,
                ]),
            ];
        });
    }

    private function periodLabel(BillingPeriod $period): string
    {
        return Carbon::create($period->year, $period->month, 1)->locale('id')->translatedFormat('M Y');
    }
}
