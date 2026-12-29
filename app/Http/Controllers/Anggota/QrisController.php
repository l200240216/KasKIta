<?php

namespace App\Http\Controllers\Anggota;

use App\Http\Controllers\Controller;
use App\Models\Bill;
use App\Models\PaymentAttempt;
use App\Services\Qris\QrisService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Illuminate\Http\Request;

final class QrisController extends Controller
{
    public function __construct(private QrisService $qris) {}

    public function create(Request $request, Bill $bill): JsonResponse|RedirectResponse
    {
        try {
            $attempt = $this->qris->create($request->user(),$bill);
        } catch (ValidationException $e) {
            if ($request->expectsJson()) {
                throw $e;
            }
            return redirect()->route('anggota.iuran.show',$bill,303)->withErrors($e->errors());
        }
        return $this->respond($request,$attempt);
    }

    public function show(Request $request, PaymentAttempt $attempt): JsonResponse|RedirectResponse
    {
        return $this->respond($request,$this->qris->show($request->user(),$attempt));
    }

    public function refresh(Request $request, PaymentAttempt $attempt): JsonResponse|RedirectResponse
    {
        return $this->respond($request,$this->qris->refresh($request->user(),$attempt));
    }

    public function recover(Request $request, PaymentAttempt $attempt): JsonResponse|RedirectResponse
    {
        return $this->respond($request,$this->qris->recover($request->user(),$attempt));
    }

    private function respond(Request $request, PaymentAttempt $attempt): JsonResponse|RedirectResponse
    {
        // Browser forms use POST/Redirect/GET so reload does not repeat charge or status mutation.
        if (! $request->expectsJson()) {
            return redirect()->route('anggota.iuran.show',['bill'=>$attempt->bill_id],303)
                ->header('Cache-Control','private, no-store');
        }
        return response()->json([
            'id'=>$attempt->id, 'bill_id'=>$attempt->bill_id, 'order_id'=>$attempt->order_id,
            'environment'=>'sandbox', 'amount'=>$attempt->amount, 'status'=>$attempt->status->value,
            'qr_url'=>$attempt->status->value === 'pending' ? $attempt->qr_url : null,
            'payment_id'=>$attempt->payment_id, 'review_reason'=>$attempt->review_reason,
            'verified_at'=>$attempt->verified_at?->toIso8601String(),
        ])->header('Cache-Control','private, no-store');
    }
}
