<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('merchant', 64);
            $table->string('idempotency_key', 128);
            $table->char('fingerprint', 64);
            $table->unsignedBigInteger('amount_minor');
            $table->char('currency', 3);
            $table->string('reference', 100);
            $table->string('status', 24);
            $table->unsignedInteger('version')->default(0);
            $table->timestamps();
            $table->unique(['merchant', 'idempotency_key'], 'payments_merchant_key_unique');
            $table->index(['merchant', 'status']);
        });
        Schema::create('payment_transitions', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('payment_id')->constrained('payments')->restrictOnDelete();
            $table->unsignedInteger('version');
            $table->string('from_status', 24)->nullable();
            $table->string('to_status', 24);
            $table->timestamp('created_at');
            $table->unique(['payment_id', 'version']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('payment_transitions');
        Schema::dropIfExists('payments');
    }
};
