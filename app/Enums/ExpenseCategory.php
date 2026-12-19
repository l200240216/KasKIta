<?php

namespace App\Enums;

enum ExpenseCategory: string
{
    case Konsumsi = 'konsumsi';
    case Operasional = 'operasional';
    case Kegiatan = 'kegiatan';
    case Lainnya = 'lainnya';

    public function label(): string
    {
        return match ($this) {
            self::Konsumsi => 'Konsumsi',
            self::Operasional => 'Operasional',
            self::Kegiatan => 'Kegiatan',
            self::Lainnya => 'Lainnya',
        };
    }
}
