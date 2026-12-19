<?php

namespace App\Http\Requests\Billing;

class StorePeriodRequest extends PeriodRequest
{
    public function rules(): array
    {
        return array_merge($this->duesRules(), [
            'month' => ['required', 'integer', 'between:1,12'],
            'year' => ['required', 'integer', 'between:2000,2100'],
        ]);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.tagihan.index', ['modal'=>'create']);
    }
}
