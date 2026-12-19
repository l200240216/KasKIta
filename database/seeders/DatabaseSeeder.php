<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;

class DatabaseSeeder extends Seeder
{
    public function run(): void
    {
        if (! config('kaskita.demo')) {
            $this->command?->info('Data demo tidak aktif. Tidak ada akun dibuat. Aktifkan KASKITA_DEMO hanya pada database development kosong.');
            return;
        }

        $this->call(DemoDataSeeder::class);
    }
}
