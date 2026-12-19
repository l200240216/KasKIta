<?php

namespace App\Models;

use App\Enums\MemberStatus;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasManyThrough;

class Member extends Model
{
    protected $fillable = ['user_id', 'phone', 'joined_at', 'status'];

    protected function casts(): array
    {
        return ['joined_at' => 'date', 'status' => MemberStatus::class];
    }

    /** Calendar date: store only YYYY-MM-DD on both MySQL DATE and SQLite. */
    public function setJoinedAtAttribute(mixed $value): void
    {
        $this->attributes['joined_at'] = $value === null ? null : $this->asDateTime($value)->toDateString();
    }

    public function user(): BelongsTo { return $this->belongsTo(User::class); }
    public function bills(): HasMany { return $this->hasMany(Bill::class); }
    public function payments(): HasManyThrough { return $this->hasManyThrough(Payment::class, Bill::class); }
    public function scopeActive(Builder $query): Builder { return $query->where('status', MemberStatus::Aktif->value); }
}
