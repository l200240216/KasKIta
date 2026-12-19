<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expenses', function (Blueprint $table): void {
            $table->id();
            $table->date('spent_at')->index();
            $table->enum('category', ['konsumsi', 'operasional', 'kegiatan', 'lainnya']);
            $table->string('description', 255);
            $table->unsignedBigInteger('amount');
            $table->string('vendor_name', 150)->nullable();
            $table->string('invoice_number', 60)->nullable();
            $table->string('receipt_path');
            $table->string('receipt_original_name');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('expenses');
    }
};
