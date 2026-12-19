<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class BillingPeriod extends Model
{
    protected $fillable = ['month', 'year', 'amount', 'due_date', 'created_by'];
    protected function casts(): array { return ['month' => 'integer', 'year' => 'integer', 'amount' => 'integer', 'due_date' => 'date']; }
    /** Calendar date: store only YYYY-MM-DD on both MySQL DATE and SQLite. */
    public function setDueDateAttribute(mixed $value): void
    {
        $this->attributes['due_date'] = $value === null ? null : $this->asDateTime($value)->toDateString();
    }

    public function creator(): BelongsTo { return $this->belongsTo(User::class, 'created_by'); }
    public function bills(): HasMany { return $this->hasMany(Bill::class); }
}
