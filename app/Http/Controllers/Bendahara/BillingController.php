<?php

namespace App\Http\Controllers\Bendahara;

use App\Http\Controllers\Controller;
use App\Http\Requests\Billing\StorePeriodRequest;
use App\Http\Requests\Billing\UpdatePeriodRequest;
use App\Models\Bill;
use App\Models\BillingPeriod;
use App\Services\BillingService;
use App\Services\CashService;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class BillingController extends Controller
{
    public function __construct(private BillingService $billing, private CashService $cash) {}

    public function index(Request $request): View
    {
        return $this->renderIndex($request);
    }

    public function show(Request $request, Bill $bill): View
    {
        $bill->load('member.user','billingPeriod','payment');

        return $this->renderIndex($request, $bill);
    }

    public function store(StorePeriodRequest $request): RedirectResponse
    {
        try {
            $period = $this->billing->publish($request->user(), $request->validated());
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.tagihan.index',['modal'=>'create'])->withErrors($e->errors())->withInput();
        }
        return $this->periodRedirect($period)->with('success', 'Tagihan bulanan berhasil diterbitkan untuk '.$period->bills()->count().' anggota.');
    }

    public function update(UpdatePeriodRequest $request, BillingPeriod $period): RedirectResponse
    {
        try {
            $this->billing->update($request->user(), $period, $request->validated());
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.tagihan.index',['bulan'=>$period->month,'tahun'=>$period->year,'modal'=>'edit'])
                ->withErrors($e->errors())->withInput();
        }
        return $this->periodRedirect($period)->with('success','Periode tagihan berhasil diperbarui.');
    }

    public function destroy(Request $request, BillingPeriod $period): RedirectResponse
    {
        try {
            $this->billing->destroy($request->user(), $period);
        } catch (ValidationException $e) {
            return redirect()->route('bendahara.tagihan.index',['bulan'=>$period->month,'tahun'=>$period->year,'modal'=>'delete'])->withErrors($e->errors());
        }
        return $this->periodRedirect($period)->with('success','Periode dan tagihan tanpa pembayaran berhasil dihapus.');
    }

    private function periodRedirect(BillingPeriod $period): RedirectResponse
    {
        return redirect()->route('bendahara.tagihan.index',['bulan'=>$period->month,'tahun'=>$period->year]);
    }

    private function renderIndex(Request $request, ?Bill $selected = null): View
    {
        $data = $request->validate([
            'bulan'=>['nullable','integer','between:1,12'],
            'tahun'=>['nullable','integer','between:2000,2100'],
            'q'=>['nullable','string','max:100'],
            'status'=>['nullable',Rule::in(['lunas','belum_lunas','menunggak'])],
            'modal'=>['nullable',Rule::in(['create','edit','delete','detail'])],
            'page'=>['nullable','integer','min:1'],
        ]);
        $month = $selected ? $selected->billingPeriod->month : (int) ($data['bulan'] ?? now()->month);
        $year = $selected ? $selected->billingPeriod->year : (int) ($data['tahun'] ?? now()->year);
        $q = trim($data['q'] ?? '');
        $status = $data['status'] ?? null;
        $modal = $selected ? 'detail' : ($data['modal'] ?? null);

        $period = BillingPeriod::where('month',$month)->where('year',$year)->first();
        abort_if(in_array($modal,['edit','delete'],true) && ! $period,404);
        abort_if($modal === 'detail' && ! $selected,404);

        $base = Bill::query()->where('billing_period_id', $period?->id ?? 0);
        $counts = $period ? $this->cash->statusCounts($period) : ['lunas'=>0,'belum_lunas'=>0,'menunggak'=>0,'total'=>0];
        $unpaid = (int) (clone $base)->doesntHave('payment')->sum('amount');
        $overdue = (int) (clone $base)->menunggak()->sum('amount');
        $query = (clone $base)->with('member.user','billingPeriod','payment');

        if ($q !== '') {
            $query->whereHas('member.user', fn ($user)=>$user->where('name','like','%'.$q.'%'));
        }
        $this->billing->applyStatus($query,$status);
        $filters = array_filter(['bulan'=>$month,'tahun'=>$year,'q'=>$q,'status'=>$status],fn ($v)=>$v !== null && $v !== '');
        $bills = $query->orderBy('id')->paginate(6)->withPath(route('bendahara.tagihan.index'))->appends($filters);
        if ($bills->currentPage() > 1) {
            $filters['page'] = $bills->currentPage();
        }

        $years = BillingPeriod::query()->distinct()->pluck('year')->concat([$year,now()->year,now()->year+1])->unique()->sortDesc()->values();

        return view('bendahara.billing.index',[
            'period'=>$period,'month'=>$month,'year'=>$year,'q'=>$q,'status'=>$status,'modal'=>$modal,'selected'=>$selected,
            'counts'=>$counts,'unpaid'=>$unpaid,'overdue'=>$overdue,'bills'=>$bills,'filters'=>$filters,'years'=>$years,
            'eligible'=>$this->billing->eligibleMembers()->count(),
            'locked'=>$period ? $this->billing->hasEverPayment($period) : false,
        ]);
    }
}
