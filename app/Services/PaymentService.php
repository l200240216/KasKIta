<?php

namespace App\Services;

use App\Enums\Role;
use App\Enums\PaymentMethod;
use App\Models\PaymentAttempt;
use App\Models\AuditLog;
use App\Models\Bill;
use App\Models\Payment;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PaymentService
{
    public function __construct(private CashService $cash, private AuditLogger $audit) {}

    public function record(User $actor, array $data): Payment
    {
        $this->authorize($actor);
        $this->validateManualMethod($data);
        return DB::transaction(function () use ($actor,$data): Payment {
            $this->cash->acquireMutationLock();
            $bill = Bill::query()->lockForUpdate()->find($data['bill_id']);
            if (! $bill || $bill->amount <= 0) {
                throw ValidationException::withMessages(['bill_id'=>'Tagihan tidak tersedia atau nominalnya tidak valid.']);
            }
            if ($bill->payment()->exists()) {
                throw ValidationException::withMessages(['bill_id'=>'Tagihan ini sudah lunas. Pembayaran ganda tidak diizinkan.']);
            }

            $this->guardAttempt($bill->id);

            // Include unpaid invoices of inactive members; treasurer can settle their existing debts.
            $bill->load('member.user','billingPeriod');
            $reference = $this->nextReference($data['paid_at'],$bill->member->user->name);
            $payment = Payment::create([
                'bill_id'=>$bill->id,
                'amount'=>$bill->amount, // Never trust or accept the submitted amount.
                'paid_at'=>$data['paid_at'],
                'method'=>$data['method'],
                'reference_code'=>$reference,
                'recorded_by'=>$actor->id,
            ]);
            $payment->setRelation('bill',$bill);
            $this->audit->log($actor,'created','payment',$payment->id,null,$this->snapshot($payment));

            return $payment;
        },3);
    }

    public function correct(User $actor, Payment $target, array $data): void
    {
        $this->authorize($actor);
        $this->validateManualMethod($data);
        DB::transaction(function () use ($actor,$target,$data): void {
            $this->cash->acquireMutationLock();
            $payment = Payment::query()->lockForUpdate()->findOrFail($target->id);
            if ($payment->method === PaymentMethod::Qris) {
                throw ValidationException::withMessages(['payment'=>'Pembayaran QRIS terverifikasi tidak bisa diedit atau dihapus manual.']);
            }
            $this->guardAttempt($payment->bill_id);
            if ($this->cash->balance() < 0) {
                throw ValidationException::withMessages(['payment'=>'Koreksi dibatalkan karena saldo kas saat ini negatif.']);
            }
            $payment->load('bill');
            $before = $this->snapshot($payment);
            // Amount, bill, reference, and original recorder are immutable.
            $payment->update(['paid_at'=>$data['paid_at'],'method'=>$data['method']]);
            $after = $this->snapshot($payment);
            if ($before !== $after) {
                $this->audit->log($actor,'updated','payment',$payment->id,$before,$after);
            }
        },3);
    }

    public function destroy(User $actor, Payment $target): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor,$target): void {
            $this->cash->acquireMutationLock();
            $payment = Payment::query()->lockForUpdate()->findOrFail($target->id);
            if ($payment->method === PaymentMethod::Qris) {
                throw ValidationException::withMessages(['payment'=>'Pembayaran QRIS terverifikasi tidak bisa diedit atau dihapus manual.']);
            }
            $this->guardAttempt($payment->bill_id);
            if ($this->cash->balance() < $payment->amount) {
                throw ValidationException::withMessages(['payment'=>'Pembayaran tidak dapat dihapus karena akan menyebabkan saldo kas negatif.']);
            }
            $payment->load('bill');
            $this->audit->log($actor,'deleted','payment',$payment->id,$this->snapshot($payment),null);
            $payment->delete();
            // Bill status is calculated automatically from the payment relation and due date.
        },3);
    }

    private function validateManualMethod(array $data): void
    {
        if (! in_array($data['method'] ?? null, array_column(PaymentMethod::manualCases(), 'value'), true)) {
            throw ValidationException::withMessages(['method'=>'Pembayaran manual hanya tunai atau transfer bank.']);
        }
    }

    private function guardAttempt(int $billId): void
    {
        if (PaymentAttempt::where('bill_id', $billId)->where(function ($q) {
            $q->whereNotNull('active_bill_id')->orWhere('status', 'needs_review');
        })->exists()) {
            throw ValidationException::withMessages(['payment'=>'Tagihan memiliki transaksi QRIS yang belum terselesaikan. Cek status sebelum melakukan pencatatan manual.']);
        }
    }

    private function nextReference(string $date, string $name): string
    {
        $words = preg_split('/[^A-Za-z]+/',Str::ascii($name),-1,PREG_SPLIT_NO_EMPTY);
        $initials = substr(implode('',array_map(fn ($word)=>strtoupper(substr($word,0,1)),$words ?: [])),0,6) ?: 'AG';
        $prefix = 'REF-'.Carbon::createFromFormat('!Y-m-d',$date)->format('Ymd').'-'.$initials.'-';
        $max = 0;

        $scan = function (?string $reference) use ($prefix,&$max): void {
            if ($reference === null || !str_starts_with($reference,$prefix)) {
                return;
            }
            $suffix = substr($reference,strlen($prefix));
            if (preg_match('/^[0-9]{1,10}$/D',$suffix)) {
                $max = max($max,(int)$suffix);
            }
        };

        foreach (Payment::where('reference_code','like',$prefix.'%')->pluck('reference_code') as $reference) {
            $scan($reference);
        }
        // A removed or corrected payment's old reference must not be reallocated.
        foreach (AuditLog::where('auditable_type','payment')
            ->where(function ($q) use ($prefix): void {
                $q->where('old_values->reference_code','like',$prefix.'%')
                    ->orWhere('new_values->reference_code','like',$prefix.'%');
            })->select('old_values','new_values')->cursor() as $log) {
            $scan($log->old_values['reference_code'] ?? null);
            $scan($log->new_values['reference_code'] ?? null);
        }

        return $prefix.str_pad((string)($max+1),2,'0',STR_PAD_LEFT);
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->role === Role::Bendahara,403);
    }

    private function snapshot(Payment $payment): array
    {
        // BillingService depends on billing_period_id remaining in historical snapshots.
        return [
            'billing_period_id'=>(int)$payment->bill->billing_period_id,
            'bill_id'=>(int)$payment->bill_id,
            'member_id'=>(int)$payment->bill->member_id,
            'amount'=>$payment->amount,
            'paid_at'=>$payment->paid_at->toDateString(),
            'method'=>$payment->method->value,
            'reference_code'=>$payment->reference_code,
            'recorded_by'=>(int)$payment->recorded_by,
        ];
    }
}
