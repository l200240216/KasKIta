<?php

namespace App\Services;

use App\Models\Expense;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

final class ReportService
{
    public function __construct(private CashService $cash, private ReceiptStorage $receipts) {}

    /** One source of report data for the on-screen preview, PDF, and Excel. */
    public function monthly(int $month, int $year, User $author): array
    {
        return DB::transaction(function () use ($month, $year, $author): array {
            // All app financial writes acquire this same lock first. Release it
            // before rendering PDF or XLSX; no database changes occur here.
            $this->cash->acquireMutationLock();

            $start=Carbon::create($year,$month,1)->startOfMonth();
            $from=$start->toDateString();
            $to=$start->copy()->endOfMonth()->toDateString();

            $payments=$this->cash->filterDates(Payment::query(), 'paid_at', $from, $to)
                ->with('bill.member.user','bill.billingPeriod')->get()
                ->map(function (Payment $payment): array {
                    $period=$payment->bill->billingPeriod;
                    $label=Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('M Y');

                    return [
                        'date'=>$payment->paid_at->toDateString(),
                        'id'=>$payment->id,
                        'description'=>'Iuran '.$label.' — '.$payment->bill->member->user->name.' ('.$payment->method->label().')',
                        'type'=>'Pemasukan',
                        'income'=>$payment->amount,
                        'expense'=>null,
                    ];
                });
            $expenses=$this->cash->filterDates(Expense::query(), 'spent_at', $from, $to)->get()
                ->map(fn (Expense $expense): array => [
                    'date'=>$expense->spent_at->toDateString(),
                    'id'=>$expense->id,
                    'description'=>$expense->description.' ('.($this->receipts->info($expense->receipt_path)?'Nota terlampir':'Nota tidak tersedia').')',
                    'type'=>'Pengeluaran',
                    'income'=>null,
                    'expense'=>$expense->amount,
                ]);

            $transactions=collect($payments->all())->merge($expenses->all())
                ->sortByDesc(fn (array $row)=>sprintf('%s-%d-%020d',$row['date'],$row['income']!==null?1:0,$row['id']))
                ->values();

            $opening=$this->cash->openingBalance($month,$year);
            $income=$this->cash->totalIncome($from,$to);
            $expense=$this->cash->totalExpense($from,$to);
            $closing=$this->cash->balance($to);

            // Keep integers throughout. A mismatch indicates an inconsistent source,
            // and must not silently produce an incorrect financial report.
            if ($opening+$income-$expense!==$closing ||
                (int)$transactions->sum('income')!==$income || (int)$transactions->sum('expense')!==$expense) {
                throw new \LogicException('Ringkasan dan rincian laporan tidak konsisten.');
            }

            return [
                'month'=>$month,'year'=>$year,'periodLabel'=>$start->locale('id')->translatedFormat('F Y'),
                'opening'=>$opening,'income'=>$income,'expense'=>$expense,'closing'=>$closing,
                'transactions'=>$transactions,
                'author'=>$author->name,
                'generatedAt'=>now()->timezone('Asia/Jakarta')->locale('id')->translatedFormat('d M Y, H:i').' WIB',
                'filename'=>sprintf('KasKita-Laporan-%04d-%02d',$year,$month),
            ];
        },3);
    }
}
