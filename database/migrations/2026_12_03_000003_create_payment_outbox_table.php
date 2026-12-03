<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('payment_outbox', function (Blueprint $table) {
            $table->foreignUuid('payment_id')->primary()->constrained('payments')->restrictOnDelete();
            $table->string('provider', 24);
            $table->string('scenario', 24);
            $table->string('status', 24);
            $table->unsignedInteger('attempts')->default(0);
            $table->uuid('lease_token')->nullable();
            $table->timestamp('available_at');
            $table->string('provider_reference', 80)->nullable();
            $table->unique(['provider', 'provider_reference']);
            $table->index(['status', 'available_at']);
            $table->timestamps();
        });
        Schema::table('webhook_inbox', function (Blueprint $table) {
            $table->timestamp('processed_at')->nullable();
            $table->timestamp('next_attempt_at')->nullable();
            $table->index(['status', 'next_attempt_at']);
        });
    }

    public function down(): void
    {
        Schema::table('webhook_inbox', function (Blueprint $table) {
            $table->dropIndex(['status', 'next_attempt_at']);
            $table->dropColumn(['processed_at', 'next_attempt_at']);
        });
        Schema::dropIfExists('payment_outbox');
    }
};
