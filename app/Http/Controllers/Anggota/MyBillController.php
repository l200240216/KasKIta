<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\Member;
use App\Models\PaymentAttempt;
use App\Enums\PaymentAttemptStatus;
use App\Services\Qris\MidtransSandboxClient;
use App\Services\BillingService;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MyBillController extends Controller
{
    public function __construct(private BillingService $billing, private MidtransSandboxClient $qris) {}

    public function index(Request $request): View
    {
        return $this->renderIndex($request,$request->user()->member()->firstOrFail());
    }

    public function show(Request $request, Bill $bill): View
    {
        $member = $request->user()->member()->firstOrFail();
        abort_unless((int) $bill->member_id === (int) $member->id,404);
        $bill->load('billingPeriod','payment');

        return $this->renderIndex($request,$member,$bill);
    }

    private function renderIndex(Request $request, Member $member, ?Bill $selected = null): View
    {
        $data = $request->validate([
            'tahun'=>['nullable','integer','between:2000,2100'],
            'status'=>['nullable',Rule::in(['lunas','belum_lunas','menunggak'])],
            'page'=>['nullable','integer','min:1'],
        ]);
        $year = (int) ($data['tahun'] ?? $selected?->billingPeriod->year ?? now()->year);
        $status = $data['status'] ?? null;
        // Every private query is scoped by the session's member ID, not user input.
        $base = Bill::where('member_id',$member->id);
        $current = (clone $base)->whereHas('billingPeriod',fn ($p)=>$p->where('month',now()->month)->where('year',now()->year))->with('billingPeriod','payment')->first();
        $yearQuery = (clone $base)->whereHas('billingPeriod',fn ($p)=>$p->where('year',$year));
        $annualPaid = (int) (clone $yearQuery)->lunas()->sum('amount');
        $overdue = (int) (clone $base)->menunggak()->sum('amount');
        $paidCount = (clone $yearQuery)->lunas()->count();
        $totalCount = (clone $yearQuery)->count();

        $query = (clone $yearQuery)->with('billingPeriod','payment');
        $this->billing->applyStatus($query,$status);
        $filters = array_filter(['tahun'=>$year,'status'=>$status],fn ($v)=>$v !== null);
        $bills = $query->join('billing_periods','billing_periods.id','=','bills.billing_period_id')
            ->select('bills.*')->orderByDesc('billing_periods.year')->orderByDesc('billing_periods.month')
            ->paginate(6)->withPath(route('anggota.iuran.index'))->appends($filters);
        if ($bills->currentPage() > 1) {
            $filters['page'] = $bills->currentPage();
        }

        $years = (clone $base)->join('billing_periods','billing_periods.id','=','bills.billing_period_id')
            ->distinct()->pluck('billing_periods.year')->concat([$year,now()->year])->unique()->sortDesc()->values();

        $qrisAvailable = $this->qris->available();
        $qrisAttempt = null;
        // Only load an attempt for a bill already confirmed to belong to this member.
        // Prioritise unresolved review across ALL historical orders before the active slot.
        if ($qrisAvailable && $selected) {
            $attempts = PaymentAttempt::where('bill_id',$selected->id);
            $qrisAttempt = (clone $attempts)->where('status',PaymentAttemptStatus::NeedsReview->value)->latest('id')->first()
                ?? (clone $attempts)->where('active_bill_id',$selected->id)->latest('id')->first()
                ?? (clone $attempts)->latest('id')->first();
        }

        return view('anggota.billing.index',compact('year','status','current','annualPaid','overdue','paidCount','totalCount','selected','bills','filters','years','qrisAvailable','qrisAttempt'));
    }
}
