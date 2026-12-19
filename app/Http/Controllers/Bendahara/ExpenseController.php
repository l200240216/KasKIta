<?php

namespace App\Http\Controllers\Bendahara;

use App\Enums\ExpenseCategory;
use App\Http\Controllers\Controller;
use App\Http\Requests\Expenses\StoreExpenseRequest;
use App\Http\Requests\Expenses\UpdateExpenseRequest;
use App\Models\Expense;
use App\Services\ExpenseListing;
use App\Services\ExpenseService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class ExpenseController extends Controller
{
    public function __construct(private ExpenseListing $listing,private ExpenseService $service) {}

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

    public function store(StoreExpenseRequest $request): RedirectResponse
    {
        try {
            $expense=$this->service->create($request->user(),$request->validated(),$request->file('receipt'));
        } catch (ValidationException $exception) {
            return redirect()->route('bendahara.pengeluaran.index',['modal'=>'create'])
                ->withErrors($exception->errors())->withInput($request->except('receipt'));
        }
        return $this->monthRedirect($expense)->with('success','Pengeluaran dan bukti nota berhasil disimpan.');
    }

    public function update(UpdateExpenseRequest $request,Expense $expense): RedirectResponse
    {
        try {
            $updated=$this->service->update($request->user(),$expense,$request->validated(),$request->file('receipt'));
        } catch (ValidationException $exception) {
            return redirect()->route('bendahara.pengeluaran.show',['expense'=>$expense,'modal'=>'edit'])
                ->withErrors($exception->errors())->withInput($request->except('receipt'));
        }
        return $this->monthRedirect($updated)->with('success','Pengeluaran berhasil diperbarui.');
    }

    public function destroy(Request $request,Expense $expense): RedirectResponse
    {
        $this->service->destroy($request->user(),$expense);
        return $this->monthRedirect($expense)->with('success','Pengeluaran dihapus. Saldo diperbarui dan nota historis tetap tersimpan.');
    }

    private function monthRedirect(Expense $expense): RedirectResponse
    {
        return redirect()->route('bendahara.pengeluaran.index',['bulan'=>$expense->spent_at->month,'tahun'=>$expense->spent_at->year]);
    }

    private function renderIndex(Request $request,?Expense $selected=null): View
    {
        $data=$request->validate([
            'bulan'=>['nullable','integer','between:1,12'],
            'tahun'=>['nullable','integer','between:2000,2100'],
            'q'=>['nullable','string','max:100'],
            'category'=>['nullable',Rule::in(array_column(ExpenseCategory::cases(),'value'))],
            'modal'=>['nullable',Rule::in(['create','edit','delete','receipt'])],
            'page'=>['nullable','integer','min:1'],
        ]);
        $modal=$data['modal']??($selected?'receipt':null);
        abort_if($selected && $modal==='create',404);
        abort_if(!$selected && in_array($modal,['edit','delete','receipt'],true),404);
        $month=$selected ? $selected->spent_at->month : (int)($data['bulan']??now()->month);
        $year=$selected ? $selected->spent_at->year : (int)($data['tahun']??now()->year);

        return view('bendahara.expenses.index',array_merge(
            $this->listing->read($month,$year,trim($data['q']??''),$data['category']??null,'bendahara.pengeluaran.index',$selected),
            ['modal'=>$modal]
        ));
    }
}
