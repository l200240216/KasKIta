<?php

namespace App\Http\Requests\Payments;

class StorePaymentRequest extends PaymentRequest
{
    public function rules(): array
    {
        return array_merge($this->paymentRules(),['bill_id'=>['required','integer','exists:bills,id']]);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.pembayaran.index',['modal'=>'create']);
    }
}
