<?php

namespace App\Models;

use App\Enums\ExpenseCategory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Expense extends Model
{
    protected $fillable = ['spent_at', 'category', 'description', 'amount', 'vendor_name', 'invoice_number', 'receipt_path', 'receipt_original_name', 'recorded_by'];
    protected function casts(): array { return ['spent_at' => 'date', 'amount' => 'integer', 'category' => ExpenseCategory::class]; }
    /** Calendar date: store only YYYY-MM-DD on both MySQL DATE and SQLite. */
    public function setSpentAtAttribute(mixed $value): void
    {
        $this->attributes['spent_at'] = $value === null ? null : $this->asDateTime($value)->toDateString();
    }

    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
