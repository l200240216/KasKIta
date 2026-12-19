<?php

namespace App\Http\Controllers\Anggota;

use App\Enums\ExpenseCategory;
use App\Http\Controllers\Controller;
use App\Models\Expense;
use App\Services\ExpenseListing;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class GroupExpenseController extends Controller
{
    public function __construct(private ExpenseListing $listing) {}

    public function index(Request $request): View
    {
        return $this->renderIndex($request);
    }

    public function show(Request $request,Expense $expense): View
    {
        Gate::authorize('view',$expense);
        $expense->load('recorder');
        return $this->renderIndex($request,$expense);
    }

    private function renderIndex(Request $request,?Expense $selected=null): View
    {
        $data=$request->validate([
            'bulan'=>['nullable','integer','between:1,12'],
            'tahun'=>['nullable','integer','between:2000,2100'],
            'q'=>['nullable','string','max:100'],
            'category'=>['nullable',Rule::in(array_column(ExpenseCategory::cases(),'value'))],
            'page'=>['nullable','integer','min:1'],
        ]);
        $month=$selected ? $selected->spent_at->month : (int)($data['bulan']??now()->month);
        $year=$selected ? $selected->spent_at->year : (int)($data['tahun']??now()->year);
        return view('anggota.expenses.index',$this->listing->read($month,$year,trim($data['q']??''),$data['category']??null,'anggota.pengeluaran.index',$selected));
    }
}
