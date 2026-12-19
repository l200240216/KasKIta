<?php

namespace App\Http\Requests\Billing;

use App\Enums\Role;
use Illuminate\Foundation\Http\FormRequest;

abstract class PeriodRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->role === Role::Bendahara;
    }

    protected function duesRules(): array
    {
        return [
            'amount' => ['required', 'integer', 'min:1', 'max:1000000000'],
            'due_date' => ['required', 'date_format:Y-m-d'],
        ];
    }

    public function messages(): array
    {
        return [
            'month.required' => 'Pilih bulan tagihan.',
            'month.between' => 'Bulan tidak valid.',
            'year.required' => 'Pilih tahun tagihan.',
            'year.between' => 'Tahun harus antara 2000 dan 2100.',
            'amount.required' => 'Nominal iuran wajib diisi.',
            'amount.integer' => 'Nominal harus berupa bilangan bulat Rupiah.',
            'amount.min' => 'Nominal iuran harus lebih dari Rp 0.',
            'amount.max' => 'Nominal iuran maksimal Rp 1.000.000.000.',
            'due_date.required' => 'Batas waktu pembayaran wajib diisi.',
            'due_date.date_format' => 'Tanggal jatuh tempo tidak valid.',
        ];
    }
}
