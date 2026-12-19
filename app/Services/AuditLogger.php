<?php

namespace App\Services;

use App\Models\AuditLog;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use LogicException;

class AuditLogger
{
    /** Use field allowlists at call sites; this denies common sensitive keys as defense in depth. */
    public function log(?User $actor, string $action, string $type, int $id, ?array $before = null, ?array $after = null): AuditLog
    {
        if (DB::transactionLevel() < 1) {
            throw new LogicException('Audit harus ditulis dalam transaction yang sama dengan perubahan data.');
        }
        if (! in_array($action, ['created', 'updated', 'deleted'], true) ||
            ! in_array($type, ['member', 'billing_period', 'payment', 'expense'], true)) {
            throw new LogicException('Jenis audit tidak valid.');
        }

        return AuditLog::create([
            'user_id' => $actor?->id, 'action' => $action,
            'auditable_type' => $type, 'auditable_id' => $id,
            'old_values' => $this->removeSecrets($before), 'new_values' => $this->removeSecrets($after),
            'created_at' => now(),
        ]);
    }

    private function removeSecrets(?array $values): ?array
    {
        if ($values === null) { return null; }
        foreach ($values as $key => $value) {
            if (is_string($key) && preg_match('/password|secret|token|api.?key|credential/i', $key)) {
                unset($values[$key]);
            } elseif (is_array($value)) {
                $values[$key] = $this->removeSecrets($value);
            }
        }
        return $values;
    }
}
