<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_attempts', function (Blueprint $table): void {
            $table->id();
            $table->foreignId('bill_id')->constrained('bills')->restrictOnDelete();
            $table->foreignId('initiated_by')->constrained('users')->restrictOnDelete();
            // Populated only while the attempt holds a reservation. Unique permits one
            // unresolved attempt per bill; nullable permits many historical attempts.
            // The future service must atomically keep active_bill_id equal to bill_id.
            $table->foreignId('active_bill_id')->nullable()->unique()->constrained('bills')->restrictOnDelete();
            $table->foreignId('payment_id')->nullable()->unique()->constrained('payments')->restrictOnDelete();
            $table->string('order_id', 50)->unique();
            $table->string('provider', 20)->default('midtrans');
            $table->string('environment', 12)->default('sandbox');
            $table->unsignedBigInteger('amount');
            $table->string('status', 20)->default('creating')->index();
            $table->string('provider_transaction_id', 80)->nullable()->unique();
            $table->string('provider_status', 40)->nullable();
            $table->text('qr_url')->nullable();
            $table->dateTime('expires_at')->nullable();
            $table->dateTime('verified_at')->nullable();
            $table->dateTime('settled_at')->nullable();
            $table->string('review_reason', 80)->nullable();
            $table->timestamps();
            $table->index(['bill_id', 'created_at']);
        });
    }

    public function down(): void
    {
        // Forbid silent loss of attempts even on a developer rollback.
        if (DB::table('payment_attempts')->exists()) {
            throw new \LogicException('Payment attempts exist. Do not roll back without a reviewed backup/reconciliation.');
        }
        Schema::dropIfExists('payment_attempts');
    }
};
