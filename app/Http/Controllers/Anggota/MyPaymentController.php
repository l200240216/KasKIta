<?php

namespace App\Http\Controllers\Anggota;

use App\Enums\PaymentMethod;
use App\Http\Controllers\Controller;
use App\Models\BillingPeriod;
use App\Models\Member;
use App\Models\Payment;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyPaymentController extends Controller
{
    public function index(Request $request): View
    {
        return $this->renderIndex($request,$request->user()->member()->firstOrFail());
    }

    public function show(Request $request, Payment $payment): View
    {
        Gate::authorize('view',$payment);
        $payment->load('bill.billingPeriod','bill.member.user','recorder');

        return $this->renderIndex($request,$request->user()->member()->firstOrFail(),$payment);
    }

    private function renderIndex(Request $request, Member $member, ?Payment $selected=null): View
    {
        $data=$request->validate([
            'tahun'=>['nullable','integer','between:2000,2100'],
            'q'=>['nullable','string','max:100'],
            'method'=>['nullable',Rule::in(array_column(PaymentMethod::cases(),'value'))],
            'page'=>['nullable','integer','min:1'],
        ]);
        $year=$selected ? $selected->paid_at->year : (int)($data['tahun']??now()->year);
        $q=trim($data['q']??'');
        $method=$data['method']??null;

        // Never use a submitted member ID. All aggregates and receipt links use the session owner.
        $base=Payment::whereHas('bill',fn ($bill)=>$bill->where('member_id',$member->id));
        $annual=(clone $base)->whereYear('paid_at',$year);
        $total=(int)(clone $annual)->sum('amount');
        $paidCount=(clone $annual)->count();
        $latest=(clone $base)->orderByDesc('paid_at')->orderByDesc('id')->first();
        $dominant=(clone $annual)->selectRaw('method, COUNT(*) as total')->groupBy('method')->orderByDesc('total')->orderBy('method')->first()?->method;

        $query=(clone $annual)->with('bill.billingPeriod');
        if ($q!=='') {
            $needle=Str::lower($q);
            $periodIds=BillingPeriod::all(['id','month','year'])->filter(function (BillingPeriod $period) use ($needle): bool {
                $label=Carbon::create($period->year,$period->month,1)->locale('id')->translatedFormat('F Y');
                return Str::contains(Str::lower($label),$needle)
                    || Str::contains(sprintf('%02d/%d',$period->month,$period->year),$needle);
            })->pluck('id')->all();
            $query->where(function ($match) use ($q,$periodIds): void {
                $match->where('reference_code','like','%'.$q.'%')
                    ->orWhereHas('bill',fn ($bill)=>$bill->whereIn('billing_period_id',$periodIds));
            });
        }
        if ($method!==null) {
            $query->where('method',$method);
        }
        $filters=array_filter(['tahun'=>$year,'q'=>$q,'method'=>$method],fn ($v)=>$v!==null && $v!=='');
        $payments=$query->orderByDesc('paid_at')->orderByDesc('id')->paginate(8)->withPath(route('anggota.riwayat.index'))->appends($filters);
        if ($payments->currentPage()>1) {
            $filters['page']=$payments->currentPage();
        }

        return view('anggota.payments.index',compact('year','q','method','total','paidCount','latest','dominant','payments','filters','selected'));
    }
}
