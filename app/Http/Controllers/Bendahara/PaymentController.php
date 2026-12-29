<?php

namespace App\Http\Controllers\Bendahara;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Http\Requests\Payments\StorePaymentRequest;
use App\Http\Requests\Payments\UpdatePaymentRequest;
use App\Models\Bill;
use App\Models\Payment;
use App\Services\CashService;
use App\Services\PaymentService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class PaymentController extends Controller
{
    public function __construct(private PaymentService $payments, private CashService $cash) {}

    public function index(Request $request): View
    {
        return $this->renderIndex($request);
    }

    public function show(Request $request, Payment $payment): View
    {
        Gate::authorize('view',$payment);
        $payment->load('bill.member.user','bill.billingPeriod','recorder');

        return $this->renderIndex($request,$payment);
    }

    public function store(StorePaymentRequest $request): RedirectResponse
    {
        try {
            $payment = $this->payments->record($request->user(),$request->validated());
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.pembayaran.index',['modal'=>'create'])->withErrors($e->errors())->withInput();
        }

        return $this->monthRedirect($payment)->with('success','Pembayaran iuran berhasil dicatat. Referensi: '.$payment->reference_code);
    }

    public function update(UpdatePaymentRequest $request, Payment $payment): RedirectResponse
    {
        try {
            $this->payments->correct($request->user(),$payment,$request->validated());
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.pembayaran.show',['payment'=>$payment,'modal'=>'edit'])->withErrors($e->errors())->withInput();
        }

        return $this->monthRedirect($payment->fresh())->with('success','Pembayaran berhasil diperbarui.');
    }

    public function destroy(Request $request, Payment $payment): RedirectResponse
    {
        try {
            $this->payments->destroy($request->user(),$payment);
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.pembayaran.show',['payment'=>$payment,'modal'=>'delete'])->withErrors($e->errors());
        }

        return $this->monthRedirect($payment)->with('success','Pembayaran dihapus. Status tagihan dihitung kembali.');
    }

    private function monthRedirect(Payment $payment): RedirectResponse
    {
        return redirect()->route('bendahara.pembayaran.index',['bulan'=>$payment->paid_at->month,'tahun'=>$payment->paid_at->year]);
    }

    private function renderIndex(Request $request, ?Payment $selected=null): View
    {
        $data=$request->validate([
            'bulan'=>['nullable','integer','between:1,12'],
            'tahun'=>['nullable','integer','between:2000,2100'],
            'q'=>['nullable','string','max:100'],
            'method'=>['nullable',Rule::in(array_column(PaymentMethod::cases(),'value'))],
            'modal'=>['nullable',Rule::in(['create','edit','delete','receipt'])],
            'bill_id'=>['nullable','integer','min:1'],
            'page'=>['nullable','integer','min:1'],
        ]);
        $modal=$data['modal'] ?? ($selected ? 'receipt' : null);
        if ($selected?->method === PaymentMethod::Qris && in_array($modal, ['edit','delete'], true)) {
            $modal='receipt';
        }
        abort_if($selected && $modal==='create',404);
        abort_if(!$selected && in_array($modal,['edit','delete','receipt'],true),404);
        $month=$selected ? $selected->paid_at->month : (int)($data['bulan'] ?? now()->month);
        $year=$selected ? $selected->paid_at->year : (int)($data['tahun'] ?? now()->year);
        $q=trim($data['q'] ?? '');
        $method=$data['method'] ?? null;
        $date=Carbon::create($year,$month,1)->startOfMonth();
        $from=$date->toDateString();
        $to=$date->copy()->endOfMonth()->toDateString();
        $total=$this->cash->totalIncome($from,$to);
        $query=$this->cash->filterDates(Payment::query(), 'paid_at', $from, $to)->with('bill.billingPeriod','bill.member.user');
        if ($q!=='') {
            $query->where(function ($match) use ($q): void {
                $match->where('reference_code','like','%'.$q.'%')
                    ->orWhereHas('bill.member.user',fn ($user)=>$user->where('name','like','%'.$q.'%'));
            });
        }
        if ($method!==null) {
            $query->where('method',$method);
        }
        $filters=array_filter(['bulan'=>$month,'tahun'=>$year,'q'=>$q,'method'=>$method],fn ($v)=>$v!==null && $v!=='');
        $payments=$query->orderByDesc('paid_at')->orderByDesc('id')->paginate(8)->withPath(route('bendahara.pembayaran.index'))->appends($filters);
        if ($payments->currentPage()>1) {
            $filters['page']=$payments->currentPage();
        }
        $unpaid=collect();
        $selectedBillId=(int)($data['bill_id']??0);
        if ($modal==='create') {
            $unpaid=Bill::query()->doesntHave('payment')->whereNotIn('bills.id', \App\Models\PaymentAttempt::query()->where(function ($q) {
                $q->whereNotNull('active_bill_id')->orWhere('status','needs_review');
            })->select('bill_id'))->with('member.user','billingPeriod','payment')
                ->join('billing_periods','billing_periods.id','=','bills.billing_period_id')->select('bills.*')
                ->orderBy('billing_periods.due_date')->orderBy('bills.id')->get();
        }

        return view('bendahara.payments.index',compact('month','year','q','method','total','payments','filters','modal','selected','unpaid','selectedBillId'));
    }
}
