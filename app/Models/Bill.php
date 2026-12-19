<?php

namespace App\Models;

use App\Enums\BillStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Bill extends Model
{
    protected $fillable = ['billing_period_id', 'member_id', 'amount'];
    protected function casts(): array { return ['amount' => 'integer']; }
    public function billingPeriod(): BelongsTo { return $this->belongsTo(BillingPeriod::class); }
    public function member(): BelongsTo { return $this->belongsTo(Member::class); }
    public function payment(): HasOne { return $this->hasOne(Payment::class); }

    public function scopeLunas(Builder $query): Builder { return $query->has('payment'); }

    public function scopeBelumLunas(Builder $query): Builder
    {
        return $query->doesntHave('payment')->whereHas('billingPeriod', fn (Builder $q) =>
            $q->where('due_date', '>=', today()->toDateString()));
    }

    public function scopeMenunggak(Builder $query): Builder
    {
        return $query->doesntHave('payment')->whereHas('billingPeriod', fn (Builder $q) =>
            $q->where('due_date', '<', today()->toDateString()));
    }

    public function getStatusAttribute(): BillStatus
    {
        $paid = $this->relationLoaded('payment') ? $this->payment !== null : $this->payment()->exists();
        return $paid ? BillStatus::Lunas : ($this->billingPeriod->due_date->lt(today())
            ? BillStatus::Menunggak : BillStatus::BelumLunas);
    }
}
