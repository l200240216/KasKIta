<?php

namespace App\Services;

use App\Enums\Role;
use App\Models\Expense;
use App\Models\User;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

final class ExpenseService
{
    public function __construct(private CashService $cash,private AuditLogger $audit,private ReceiptStorage $receipts) {}

    public function create(User $actor,array $data,UploadedFile $file): Expense
    {
        $this->authorize($actor);
        $receipt=$this->receipts->store($file);
        try {
            return DB::transaction(function () use ($actor,$data,$receipt): Expense {
                $this->cash->acquireMutationLock();
                $this->ensureSufficientBalance((int)$data['amount'],$this->cash->balance());
                $expense=Expense::create(array_merge($this->fields($data),$receipt,['recorded_by'=>$actor->id]));
                $this->audit->log($actor,'created','expense',$expense->id,null,$this->snapshot($expense));
                return $expense;
            },3);
        } catch (Throwable $exception) {
            $this->receipts->cleanupUnreferenced($receipt['receipt_path']);
            throw $exception;
        }
    }

    public function update(User $actor,Expense $target,array $data,?UploadedFile $file): Expense
    {
        $this->authorize($actor);
        $receipt=$file ? $this->receipts->store($file) : null;
        try {
            return DB::transaction(function () use ($actor,$target,$data,$receipt): Expense {
                $this->cash->acquireMutationLock();
                $expense=Expense::query()->lockForUpdate()->findOrFail($target->id);
                $this->ensureSufficientBalance((int)$data['amount'],$this->cash->balance()+$expense->amount);
                if (!$receipt && !$this->receipts->info($expense->receipt_path)) {
                    throw ValidationException::withMessages(['receipt'=>'Nota lama tidak ditemukan atau tidak valid. Unggah nota pengganti.']);
                }
                $before=$this->snapshot($expense);
                $expense->update(array_merge($this->fields($data),$receipt ?? []));
                $after=$this->snapshot($expense);
                if ($before !== $after) {
                    $this->audit->log($actor,'updated','expense',$expense->id,$before,$after);
                }
                // The previous receipt remains stored privately for the audit trail.
                return $expense;
            },3);
        } catch (Throwable $exception) {
            if ($receipt) {
                $this->receipts->cleanupUnreferenced($receipt['receipt_path']);
            }
            throw $exception;
        }
    }

    public function destroy(User $actor,Expense $target): void
    {
        $this->authorize($actor);
        DB::transaction(function () use ($actor,$target): void {
            $this->cash->acquireMutationLock();
            $expense=Expense::query()->lockForUpdate()->findOrFail($target->id);
            $this->audit->log($actor,'deleted','expense',$expense->id,$this->snapshot($expense),null);
            $expense->delete();
            // Never delete the private receipt for an expense with historical audit.
        },3);
    }

    private function ensureSufficientBalance(int $amount,int $available): void
    {
        if ($amount<=0 || $amount>$available) {
            throw ValidationException::withMessages(['amount'=>'Pengeluaran melebihi saldo kas yang tersedia (Rp '.number_format(max(0,$available),0,',','.').').']);
        }
    }

    private function authorize(User $actor): void
    {
        abort_unless($actor->role===Role::Bendahara,403);
    }

    private function fields(array $data): array
    {
        return [
            'spent_at'=>$data['spent_at'],
            'category'=>$data['category'],
            'description'=>$data['description'],
            'amount'=>(int)$data['amount'],
            'vendor_name'=>$data['vendor_name']??null,
            'invoice_number'=>$data['invoice_number']??null,
        ];
    }

    private function snapshot(Expense $expense): array
    {
        return [
            'spent_at'=>$expense->spent_at->toDateString(),'category'=>$expense->category->value,
            'description'=>$expense->description,'amount'=>$expense->amount,
            'vendor_name'=>$expense->vendor_name,'invoice_number'=>$expense->invoice_number,
            'receipt_path'=>$expense->receipt_path,'receipt_original_name'=>$expense->receipt_original_name,
            'recorded_by'=>(int)$expense->recorded_by,
        ];
    }
}
