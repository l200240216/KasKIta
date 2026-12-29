<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private function guardSandbox(): void
    {
        $connection = DB::connection();
        if (app()->environment('testing') && $connection->getDriverName() === 'sqlite' && $connection->getDatabaseName() === ':memory:') {
            return;
        }
        if (! app()->environment('local') || $connection->getDriverName() !== 'mysql' || $connection->getDatabaseName() !== 'kaskita_qris_sandbox') {
            throw new \LogicException('Migration QRIS hanya diizinkan pada database kaskita_qris_sandbox atau pengujian SQLite in-memory.');
        }
    }

    public function up(): void
    {
        $this->guardSandbox();
        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['tunai', 'transfer_bank', 'qris'])->change();
        });
    }

    public function down(): void
    {
        $this->guardSandbox();
        if (DB::table('payments')->where('method', 'qris')->exists() || DB::table('payment_attempts')->exists()) {
            throw new \LogicException('Riwayat QRIS tersedia. Jangan rollback tanpa rekonsiliasi.');
        }
        Schema::table('payments', function (Blueprint $table): void {
            $table->enum('method', ['tunai', 'transfer_bank'])->change();
        });
    }
};
