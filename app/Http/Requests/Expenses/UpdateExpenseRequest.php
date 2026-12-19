<?php

namespace App\Http\Requests\Expenses;

class UpdateExpenseRequest extends ExpenseRequest
{
    public function rules(): array
    {
        return $this->expenseRules(false);
    }

    protected function getRedirectUrl(): string
    {
        return route('bendahara.pengeluaran.show',['expense'=>$this->route('expense'),'modal'=>'edit']);
    }
}
