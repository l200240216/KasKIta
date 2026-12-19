<?php

namespace App\Http\Requests\Expenses;

class StoreExpenseRequest extends ExpenseRequest
{
    public function rules(): array
    {
        return $this->expenseRules(true);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.pengeluaran.index',['modal'=>'create']);
    }
}
