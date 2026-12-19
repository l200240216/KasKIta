<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->unique()->constrained('bills')->restrictOnDelete();
            $table->unsignedBigInteger('amount');
            $table->date('paid_at')->index();
            $table->enum('method', ['tunai', 'transfer_bank']);
            $table->string('reference_code', 40)->unique();
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
