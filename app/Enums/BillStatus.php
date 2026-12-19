<?php

namespace App\Enums;

enum BillStatus: string
{
    case Lunas = 'lunas';
    case BelumLunas = 'belum_lunas';
    case Menunggak = 'menunggak';

    public function label(): string
    {
        return match ($this) {
            self::Lunas => 'Lunas',
            self::BelumLunas => 'Belum Lunas',
            self::Menunggak => 'Menunggak',
        };
    }
}
