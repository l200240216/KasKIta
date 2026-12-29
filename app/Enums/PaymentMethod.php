<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Tunai = 'tunai';
    case TransferBank = 'transfer_bank';
    case Qris = 'qris';

    public static function manualCases(): array
    {
        return [self::Tunai, self::TransferBank];
    }

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::TransferBank => 'Transfer Bank',
            self::Qris => 'QRIS (Sandbox)',
        };
    }
}
