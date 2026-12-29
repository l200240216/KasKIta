<?php

namespace App\Enums;

enum PaymentAttemptStatus: string
{
    case Creating = 'creating';
    case Pending = 'pending';
    case Unknown = 'unknown'; // Request timed out or status is indeterminate.
    case Settled = 'settled';
    case Expired = 'expired';
    case Cancelled = 'cancelled';
    case Failed = 'failed';
    case NeedsReview = 'needs_review'; // Conflicting amount, status or duplicate settlement.

    public function holdsSlot(): bool
    {
        return match ($this) {
            self::Creating, self::Pending, self::Unknown, self::NeedsReview => true,
            default => false,
        };
    }
}
