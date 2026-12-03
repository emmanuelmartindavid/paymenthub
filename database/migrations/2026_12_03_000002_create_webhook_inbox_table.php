<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('webhook_inbox', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('provider', 24);
            $table->string('event_id', 100);
            $table->string('provider_reference', 80);
            $table->string('outcome', 24);
            $table->char('fingerprint', 64);
            $table->string('status', 24)->default('received');
            $table->timestamp('received_at');
            $table->unique(['provider', 'event_id']);
            $table->index(['status', 'received_at']);
            $table->index(['provider', 'provider_reference']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('webhook_inbox');
    }
};
