<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('reconciliation_runs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('merchant', 64);
            $table->string('provider', 24);
            $table->string('batch', 100);
            $table->char('fingerprint', 64);
            $table->timestamp('created_at');
            $table->unique(['merchant', 'provider', 'batch'], 'reconciliation_batch_unique');
        });
        Schema::create('reconciliation_findings', function (Blueprint $table) {
            $table->id();
            $table->foreignUuid('run_id')->constrained('reconciliation_runs')->restrictOnDelete();
            $table->string('provider_reference', 80);
            $table->string('classification', 32);
            $table->foreignUuid('payment_id')->nullable()->constrained('payments')->restrictOnDelete();
            $table->string('internal_status', 24)->nullable();
            $table->unsignedBigInteger('internal_minor')->nullable();
            $table->char('internal_currency', 3)->nullable();
            $table->unsignedBigInteger('external_minor')->nullable();
            $table->char('external_currency', 3)->nullable();
            $table->unique(['run_id', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('reconciliation_findings');
        Schema::dropIfExists('reconciliation_runs');
    }
};
