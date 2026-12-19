<?php

namespace App\Enums;

enum PaymentMethod: string
{
    case Tunai = 'tunai';
    case TransferBank = 'transfer_bank';

    public function label(): string
    {
        return match ($this) {
            self::Tunai => 'Tunai',
            self::TransferBank => 'Transfer Bank',
        };
    }
}
