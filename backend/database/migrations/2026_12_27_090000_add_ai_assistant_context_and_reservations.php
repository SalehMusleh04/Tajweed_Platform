<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->json('context_state')->nullable()->after('expires_at');
        });

        Schema::create('ai_interaction_reservations', function (Blueprint $table): void {
            $table->id();
            $table->string('owner_key', 80);
            $table->date('usage_date');
            $table->char('idempotency_key_hash', 64);
            $table->char('request_hash', 64);
            $table->string('state', 16)->default('reserved');
            $table->char('lease_token', 64)->nullable();
            $table->timestamp('lease_expires_at')->nullable();
            $table->json('response_payload')->nullable();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('conversation_id')->nullable()->constrained('ai_conversations')->nullOnDelete();
            $table->char('guest_token', 64)->nullable();
            $table->timestamps();
            $table->unique(['owner_key', 'idempotency_key_hash'], 'ai_res_owner_idempotency_unique');
            $table->index(['owner_key', 'usage_date', 'state'], 'ai_res_owner_usage_state_idx');
            $table->index(['state', 'lease_expires_at'], 'ai_res_state_expiry_idx');
            $table->index(['guest_token', 'created_at'], 'ai_res_guest_created_idx');
            $table->index(['conversation_id', 'state'], 'ai_res_conversation_state_idx');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_interaction_reservations');
        Schema::table('ai_conversations', function (Blueprint $table): void {
            $table->dropColumn('context_state');
        });
    }
};
