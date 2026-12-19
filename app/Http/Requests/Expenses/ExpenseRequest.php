<?php

namespace App\Http\Requests\Expenses;

use App\Enums\ExpenseCategory;
use App\Enums\Role;
use App\Services\ReceiptStorage;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Rule;

abstract class ExpenseRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === Role::Bendahara;
    }

    protected function expenseRules(bool $requiredReceipt): array
    {
        return [
            'spent_at'=>['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:'.today()->toDateString()],
            'category'=>['required', Rule::in(array_column(ExpenseCategory::cases(),'value'))],
            'description'=>['required','string','max:255'],
            'amount'=>['required','integer','min:1','max:1000000000'],
            'vendor_name'=>['nullable','string','max:150'],
            'invoice_number'=>['nullable','string','max:60'],
            'receipt'=>['bail',$requiredReceipt ? 'required' : 'nullable','file','max:2048','mimes:jpg,jpeg,png,pdf','mimetypes:image/jpeg,image/png,application/pdf',function (string $attribute,mixed $value,Closure $fail): void {
                if (!($value instanceof UploadedFile) || !ReceiptStorage::matchesUpload($value)) {
                    $fail('Ekstensi dan isi file harus sesuai: JPG, PNG atau PDF.');
                }
            }],
        ];
    }

    public function messages(): array
    {
        return [
            'spent_at.required'=>'Tanggal pengeluaran wajib diisi.',
            'spent_at.date_format'=>'Tanggal pengeluaran tidak valid.',
            'spent_at.before_or_equal'=>'Tanggal pengeluaran tidak boleh di masa depan.',
            'spent_at.after_or_equal'=>'Tanggal pengeluaran tidak boleh sebelum 1 Januari 2000.',
            'category.required'=>'Pilih kategori pengeluaran.',
            'category.in'=>'Kategori pengeluaran tidak valid.',
            'description.required'=>'Keterangan pengeluaran wajib diisi.',
            'description.max'=>'Keterangan maksimal 255 karakter.',
            'amount.required'=>'Nominal pengeluaran wajib diisi.',
            'amount.integer'=>'Nominal harus berupa bilangan bulat Rupiah.',
            'amount.min'=>'Nominal pengeluaran harus lebih dari Rp 0.',
            'amount.max'=>'Nominal pengeluaran maksimal Rp 1.000.000.000.',
            'receipt.required'=>'Bukti nota wajib diunggah.',
            'receipt.file'=>'Bukti nota harus berupa file.',
            'receipt.max'=>'Ukuran bukti nota maksimal 2 MB.',
            'receipt.mimes'=>'Format bukti nota harus JPG, PNG, atau PDF.',
            'receipt.mimetypes'=>'Isi file bukti nota tidak valid.',
            'receipt.uploaded'=>'File gagal diunggah. Periksa ukuran maksimal 2 MB.',
        ];
    }
}
