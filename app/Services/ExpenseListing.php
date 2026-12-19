<?php

namespace App\Services;

use App\Models\Expense;
use Illuminate\Support\Carbon;

final class ExpenseListing
{
    public function __construct(private CashService $cash,private ReceiptStorage $receipts) {}

    public function read(int $month,int $year,string $q,?string $category,string $routeName,?Expense $selected): array
    {
        $date=Carbon::create($year,$month,1)->startOfMonth();
        $from=$date->toDateString();
        $to=$date->copy()->endOfMonth()->toDateString();
        $base=$this->cash->filterDates(Expense::query(), 'spent_at', $from, $to);
        $count=(clone $base)->count();
        $paths=(clone $base)->pluck('receipt_path');
        $complete=$paths->filter(fn ($path)=>$this->receipts->info($path)!==null)->count();
        $total=$this->cash->totalExpense($from,$to);
        $balance=$this->cash->balance();
        $query=clone $base;
        if ($q!=='') {
            $query->where('description','like','%'.$q.'%');
        }
        if ($category!==null) {
            $query->where('category',$category);
        }
        $filters=array_filter(['bulan'=>$month,'tahun'=>$year,'q'=>$q,'category'=>$category],fn ($v)=>$v!==null && $v!=='');
        $expenses=$query->orderByDesc('spent_at')->orderByDesc('id')->paginate(8)->withPath(route($routeName))->appends($filters);
        if ($expenses->currentPage()>1) {
            $filters['page']=$expenses->currentPage();
        }
        $selectedReceipt=$selected ? $this->receipts->info($selected->receipt_path) : null;

        return compact('month','year','q','category','expenses','filters','total','balance','count','complete','selected','selectedReceipt');
    }
}
