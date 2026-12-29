<?php

namespace App\Services\Qris;

use App\Enums\PaymentAttemptStatus as Status;
use App\Enums\PaymentMethod;
use App\Enums\Role;
use App\Models\Bill;
use App\Models\Member;
use App\Models\Payment;
use App\Models\PaymentAttempt;
use App\Models\User;
use App\Services\AuditLogger;
use App\Services\CashService;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class QrisService
{
    public function __construct(
        private MidtransSandboxClient $client,
        private CashService $cash,
        private AuditLogger $audit,
    ) {}

    public function create(User $actor, Bill $target): PaymentAttempt
    {
        $this->client->ensureEnabled();
        [$attempt, $created] = DB::transaction(function () use ($actor, $target): array {
            $this->cash->acquireMutationLock();
            $bill = Bill::query()->lockForUpdate()->findOrFail($target->id);
            $this->authorizeBill($actor, $bill);
            if ($bill->payment()->exists() || $bill->amount <= 0) {
                throw ValidationException::withMessages(['bill'=>'Tagihan sudah lunas atau nominal tidak valid.']);
            }
            if (PaymentAttempt::where('bill_id',$bill->id)->where('status',Status::NeedsReview->value)->exists()) {
                throw ValidationException::withMessages(['bill'=>'Transaksi sebelumnya perlu rekonsiliasi Bendahara.']);
            }
            $active = PaymentAttempt::where('active_bill_id',$bill->id)->first();
            if ($active) {
                return [$active, false];
            }
            $attempt = new PaymentAttempt();
            $attempt->forceFill([
                'bill_id'=>$bill->id, 'initiated_by'=>$actor->id, 'active_bill_id'=>$bill->id,
                'order_id'=>'KSK-SBX-'.Str::uuid()->toString(), 'provider'=>'midtrans',
                'environment'=>'sandbox', 'amount'=>$bill->amount, 'status'=>Status::Creating,
            ])->save();
            return [$attempt, true];
        }, 3);

        if (! $created) {
            return $attempt;
        }
        // Never keep a database lock while waiting for a network response.
        return $this->apply($attempt, $this->client->charge($attempt), false);
    }

    public function show(User $actor, PaymentAttempt $attempt): PaymentAttempt
    {
        $this->client->ensureEnabled();
        $this->authorizeBill($actor, $attempt->bill);
        return $attempt;
    }

    public function refresh(User $actor, PaymentAttempt $attempt): PaymentAttempt
    {
        $this->show($actor, $attempt);
        return $this->apply($attempt, $this->client->status($attempt), true);
    }

    /**
     * Only the authenticated webhook controller calls this method. Notification
     * fields are not proof of payment; GET Status is the sole state authority.
     * Return null on an unavailable/stale status so Midtrans may retry.
     */
    public function syncNotification(PaymentAttempt $attempt, string $eventCode): ?PaymentAttempt
    {
        $this->client->ensureEnabled();
        if ($attempt->provider !== 'midtrans' || $attempt->environment !== 'sandbox') {
            return null;
        }
        $data = $this->client->status($attempt);
        $code = $data['status_code'] ?? null;
        $state = $data['transaction_status'] ?? null;
        if (! is_string($state) || $state === ''
            || ! in_array($code, ['200','201','202',200,201,202], true)) {
            // Do not overwrite a good local state when Status API fails.
            return null;
        }
        if (in_array($eventCode, ['200','202'], true) && $state === 'pending') {
            // A notification suggesting a final result may arrive slightly before
            // the Status API reflects it. Ask for a retry rather than ACK as paid.
            return null;
        }
        return $this->apply($attempt, $data, true);
    }

    /**
     * Explicit recovery after the authenticated Status API reports the original order absent.
     * Preserve the exact order ID, bill, amount and reservation. Never retry with a new ID.
     */
    public function recover(User $actor, PaymentAttempt $target): PaymentAttempt
    {
        $this->show($actor, $target);
        $target = PaymentAttempt::query()->findOrFail($target->id);
        if (! $this->recoverable($target)) {
            return $target;
        }

        // A new provider check is mandatory. A stale UI 404 is never enough.
        $response = $this->client->status($target);
        if (! $this->orderMissing($response)) {
            return $this->apply($target, $response, true);
        }

        [$a, $claimed] = DB::transaction(function () use ($actor, $target): array {
            $this->cash->acquireMutationLock();
            $bill = Bill::query()->lockForUpdate()->findOrFail($target->bill_id);
            $this->authorizeBill($actor, $bill);
            $a = PaymentAttempt::query()->lockForUpdate()->findOrFail($target->id);
            if (! $this->recoverable($a)) {
                return [$a, false];
            }
            if ($bill->amount !== $a->amount || $bill->amount <= 0 || $bill->payment()->exists()
                || PaymentAttempt::where('bill_id',$bill->id)->where('status',Status::NeedsReview->value)->exists()) {
                return [$this->review($a, 'recovery_conflict'), false];
            }
            // Claim the existing order before the HTTP request. Concurrent clicks return
            // the same attempt; the provider's unique order_id adds a second guard.
            $a->forceFill(['status'=>Status::Creating,'review_reason'=>'recovering_same_order'])->save();
            return [$a, true];
        }, 3);

        if (! $claimed) {
            return $a;
        }
        return $this->apply($a, $this->client->charge($a), false);
    }

    private function neverAcknowledged(PaymentAttempt $a): bool
    {
        return $a->provider === 'midtrans' && $a->environment === 'sandbox'
            && $a->provider_transaction_id === null && $a->provider_status === null
            && $a->verified_at === null && $a->qr_url === null && $a->payment_id === null
            && $a->settled_at === null && $a->active_bill_id !== null
            && (int)$a->active_bill_id === (int)$a->bill_id;
    }

    private function recoverable(PaymentAttempt $a): bool
    {
        return $a->status === Status::Unknown && $a->review_reason === 'order_not_found'
            && $this->neverAcknowledged($a);
    }

    /** Only a JSON response from a successful authenticated GET Status can confirm absence. */
    private function orderMissing(?array $response): bool
    {
        return $response !== null
            && in_array($response['status_code'] ?? null, ['404', 404], true)
            && ! isset($response['transaction_status']) && ! isset($response['transaction_id']);
    }

    private function providerFailureReason(?array $data, bool $verified): string
    {
        // Keep a short non-sensitive diagnostic, never the body, credentials, or signature.
        $prefix = $verified ? 'status' : 'charge';
        $http = $data['_http_status'] ?? null;
        $api = $data['status_code'] ?? $data['_api_status'] ?? null;
        if ((is_int($http) || is_string($http)) && preg_match('/^[45][0-9]{2}$/D',(string)$http)) {
            return $prefix.'_http_'.$http;
        }
        if ((is_int($api) || is_string($api)) && preg_match('/^[45][0-9]{2}$/D',(string)$api)) {
            return $prefix.'_code_'.$api;
        }
        return 'provider_unavailable';
    }

    private function authorizeBill(User $actor, Bill $bill): void
    {
        abort_unless($actor->role === Role::Anggota && Member::whereKey($bill->member_id)
            ->where('user_id',$actor->id)->active()->exists(), 403);
    }

    private function apply(PaymentAttempt $target, ?array $data, bool $verified): PaymentAttempt
    {
        return DB::transaction(function () use ($target, $data, $verified): PaymentAttempt {
            $this->cash->acquireMutationLock();
            $bill = Bill::query()->lockForUpdate()->findOrFail($target->bill_id);
            $a = PaymentAttempt::query()->lockForUpdate()->findOrFail($target->id);

            if ($a->status === Status::NeedsReview) {
                // Never auto-resolve a previously detected conflict.
                return $a;
            }
            if ($data === null || ! isset($data['transaction_status'])) {
                if (in_array($a->status, [Status::Creating, Status::Pending, Status::Unknown], true)) {
                    // Allow current in-flight charge (HTTP timeout is 12 s) to finish.
                    // A stale GET response must not open a second recovery claim.
                    if ($verified && $a->status === Status::Creating && $a->updated_at->gt(now()->subMinute())) {
                        return $a;
                    }
                    $reason = $verified && $this->orderMissing($data) && $this->neverAcknowledged($a)
                        ? 'order_not_found' : $this->providerFailureReason($data, $verified);
                    // Retain the slot; a missing order is not a paid, cancelled or expired order.
                    $a->forceFill(['status'=>Status::Unknown, 'review_reason'=>$reason])->save();
                }
                return $a;
            }
            if (! $this->matches($a, $data)) {
                return $this->review($a, 'provider_identity_mismatch');
            }
            $transactionId = $data['transaction_id'];
            if (PaymentAttempt::where('provider_transaction_id',$transactionId)->where('id','!=',$a->id)->exists()) {
                return $this->review($a, 'provider_transaction_conflict');
            }
            $status = $data['transaction_status'];
            $rawCode = $data['status_code'] ?? null;
            $code = is_int($rawCode) || is_string($rawCode) ? (string)$rawCode : '';
            if (! is_string($status) || strlen($status) > 40) {
                return $this->review($a, 'invalid_provider_status');
            }
            $a->forceFill(['provider_transaction_id'=>$transactionId]);
            if ($verified) {
                $a->verified_at = now();
            }
            // Delayed responses cannot roll back paid or closed transactions.
            if ($a->status === Status::Settled) {
                if ($status === 'settlement' && $code === '200') {
                    $a->save();
                    return $a;
                }
                if ($status === 'pending') {
                    return $a;
                }
                return $this->review($a, 'status_conflict_after_settlement');
            }
            if (! $a->status->holdsSlot()) {
                if ($status === 'settlement' || in_array($status,['refund','partial_refund','chargeback','partial_chargeback'],true)) {
                    return $this->review($a, 'status_conflict_after_closure');
                }
                return $a;
            }
            $a->provider_status = $status;
            if ($status === 'pending' && in_array($code,['200','201'],true)) {
                $qr = $this->extractQr($data);
                if ($qr !== null) {
                    $a->qr_url = $qr;
                }
                $a->status = $a->qr_url !== null ? Status::Pending : Status::Unknown;
                $a->review_reason = $a->qr_url !== null ? null : 'qr_url_unavailable';
                $a->save();
                return $a;
            }
            if (! $verified) {
                // Charge does not prove settlement or closure. Always check with Status API.
                $a->forceFill(['status'=>Status::Unknown,'review_reason'=>'requires_status_check'])->save();
                return $a;
            }
            if ($status === 'settlement' && $code === '200') {
                return $this->settle($bill, $a, $data);
            }
            $closed = match ($status) {
                'expire' => Status::Expired,
                'cancel' => Status::Cancelled,
                'deny', 'failure' => Status::Failed,
                default => null,
            };
            if ($closed !== null && in_array($code,['200','202'],true)) {
                $a->forceFill(['status'=>$closed,'active_bill_id'=>null,'qr_url'=>null,'review_reason'=>null])->save();
                return $a;
            }
            return $this->review($a, 'unexpected_provider_status');
        }, 3);
    }

    private function settle(Bill $bill, PaymentAttempt $a, array $data): PaymentAttempt
    {
        $time = $this->settlementTime($data['settlement_time'] ?? null);
        if ($time === null || $bill->amount !== $a->amount || $a->active_bill_id === null
            || (int)$a->active_bill_id !== $bill->id || $bill->payment()->exists()
            || PaymentAttempt::where('bill_id',$bill->id)->where('status',Status::NeedsReview->value)->where('id','!=',$a->id)->exists()) {
            return $this->review($a,'settlement_conflict');
        }
        $payment = Payment::create([
            'bill_id'=>$bill->id, 'amount'=>$a->amount, 'paid_at'=>$time->toDateString(),
            'method'=>PaymentMethod::Qris, 'reference_code'=>'QRS-'.substr($a->order_id,8),
            'recorded_by'=>$a->initiated_by,
        ]);
        $this->audit->log(null,'created','payment',$payment->id,null,[
            'billing_period_id'=>$bill->billing_period_id,'bill_id'=>$bill->id,'member_id'=>$bill->member_id,
            'amount'=>$a->amount,'paid_at'=>$time->toDateString(),'method'=>'qris','reference_code'=>$payment->reference_code,
            'recorded_by'=>$a->initiated_by,'order_id'=>$a->order_id,'environment'=>'sandbox',
        ]);
        $a->forceFill(['status'=>Status::Settled,'payment_id'=>$payment->id,'active_bill_id'=>null,
            'settled_at'=>$time,'qr_url'=>null,'review_reason'=>null])->save();
        return $a;
    }

    private function matches(PaymentAttempt $a, array $data): bool
    {
        $amount = $data['gross_amount'] ?? null;
        if (! is_int($amount) && ! is_string($amount)) {
            return false;
        }
        if (! preg_match('/^([0-9]+)(?:\.0{1,2})?$/D',(string)$amount,$m)
            || (ltrim($m[1],'0') ?: '0') !== (string)$a->amount) {
            return false;
        }
        $id = $data['transaction_id'] ?? null;
        $merchant = config('qris.merchant_id');
        return $a->provider === 'midtrans' && $a->environment === 'sandbox'
            && ($data['order_id'] ?? null) === $a->order_id
            && ($data['payment_type'] ?? null) === 'qris'
            && ($data['currency'] ?? 'IDR') === 'IDR'
            && is_string($id) && preg_match('/^[A-Za-z0-9_-]{1,80}$/D',$id)
            && ($a->provider_transaction_id === null || $a->provider_transaction_id === $id)
            && (! is_string($merchant) || $merchant === '' || ($data['merchant_id'] ?? null) === $merchant)
            && ($data['fraud_status'] ?? 'accept') === 'accept';
    }

    private function settlementTime(mixed $raw): ?Carbon
    {
        if (! is_string($raw)) {
            return null;
        }
        try {
            $date = Carbon::createFromFormat('!Y-m-d H:i:s',$raw,'Asia/Jakarta');
            if (! $date || $date->format('Y-m-d H:i:s') !== $raw || $date->isFuture()) {
                return null;
            }
            return $date;
        } catch (\Exception) {
            return null;
        }
    }

    private function extractQr(array $data): ?string
    {
        if (! is_array($data['actions'] ?? null)) {
            return null;
        }
        foreach (['generate-qr-code-v2','generate-qr-code'] as $name) {
            foreach ($data['actions'] as $action) {
                if (! is_array($action) || ($action['name'] ?? null) !== $name || ($action['method'] ?? null) !== 'GET') {
                    continue;
                }
                $url = $action['url'] ?? null;
                if (MidtransSandboxClient::isSandboxQrUrl($url)) {
                    return $url;
                }
            }
        }
        return null;
    }

    private function review(PaymentAttempt $a, string $reason): PaymentAttempt
    {
        // Retain any occupied slot; historical attempts cannot claim another order's slot.
        $a->forceFill(['status'=>Status::NeedsReview,'review_reason'=>$reason,'qr_url'=>null])->save();
        return $a;
    }
}
