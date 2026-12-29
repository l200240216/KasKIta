<?php

namespace App\Http\Requests\Payments;

use App\Enums\PaymentMethod;
use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

abstract class PaymentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === Role::Bendahara;
    }

    protected function paymentRules(): array
    {
        return [
            'paid_at' => ['required','date_format:Y-m-d','after_or_equal:2000-01-01','before_or_equal:'.today()->toDateString()],
            'method' => ['required',Rule::in(array_column(PaymentMethod::manualCases(),'value'))],
        ];
    }

    public function messages(): array
    {
        return [
            'bill_id.required'=>'Pilih tagihan anggota.',
            'bill_id.exists'=>'Tagihan tidak ditemukan.',
            'paid_at.required'=>'Tanggal pembayaran wajib diisi.',
            'paid_at.date_format'=>'Tanggal pembayaran tidak valid.',
            'paid_at.before_or_equal'=>'Tanggal pembayaran tidak boleh di masa depan.',
            'paid_at.after_or_equal'=>'Tanggal pembayaran tidak boleh sebelum 1 Januari 2000.',
            'method.required'=>'Pilih metode pembayaran.',
            'method.in'=>'Metode pembayaran tidak valid.',
        ];
    }
}
