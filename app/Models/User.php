<?php

namespace App\Models;

use App\Enums\Role;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = ['name', 'email', 'password', 'role'];
    protected $hidden = ['password', 'remember_token'];

    protected function casts(): array
    {
        return ['email_verified_at' => 'datetime', 'password' => 'hashed', 'role' => Role::class];
    }

    public function member(): HasOne { return $this->hasOne(Member::class); }
    public function payments(): HasMany { return $this->hasMany(Payment::class, 'recorded_by'); }
    public function expenses(): HasMany { return $this->hasMany(Expense::class, 'recorded_by'); }
    public function billingPeriods(): HasMany { return $this->hasMany(BillingPeriod::class, 'created_by'); }
    public function auditLogs(): HasMany { return $this->hasMany(AuditLog::class); }
}
