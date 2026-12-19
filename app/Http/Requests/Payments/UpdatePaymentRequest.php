<?php

namespace App\Http\Requests\Payments;

class UpdatePaymentRequest extends PaymentRequest
{
    public function rules(): array
    {
        return $this->paymentRules();
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.pembayaran.show',['payment'=>$this->route('payment'),'modal'=>'edit']);
    }
}
