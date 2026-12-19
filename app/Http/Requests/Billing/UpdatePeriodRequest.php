<?php

namespace App\Http\Requests\Billing;

class UpdatePeriodRequest extends PeriodRequest
{
    public function rules(): array
    {
        return $this->duesRules();
    }

    protected function getRedirectUrl(): string
    {
        $period = $this->route('period');

        return route('bendahara.tagihan.index', ['bulan'=>$period->month,'tahun'=>$period->year,'modal'=>'edit']);
    }
}
