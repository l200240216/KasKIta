<?php

namespace App\Models;

use App\Enums\PaymentMethod;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    protected $fillable = ['bill_id', 'amount', 'paid_at', 'method', 'reference_code', 'recorded_by'];
    protected function casts(): array { return ['amount' => 'integer', 'paid_at' => 'date', 'method' => PaymentMethod::class]; }
    /** Calendar date: store only YYYY-MM-DD on both MySQL DATE and SQLite. */
    public function setPaidAtAttribute(mixed $value): void
    {
        $this->attributes['paid_at'] = $value === null ? null : $this->asDateTime($value)->toDateString();
    }

    public function bill(): BelongsTo { return $this->belongsTo(Bill::class); }
    public function recorder(): BelongsTo { return $this->belongsTo(User::class, 'recorded_by'); }
}
