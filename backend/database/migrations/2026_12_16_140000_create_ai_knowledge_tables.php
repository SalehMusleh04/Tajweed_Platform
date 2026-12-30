<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::create('quran_verses', function (Blueprint $table) {
            $table->id();
            $table->unsignedSmallInteger('surah_number');
            $table->unsignedSmallInteger('verse_number');
            $table->unsignedSmallInteger('juz')->nullable();
            $table->text('text_uthmani');
            $table->text('text_normalized');
            $table->string('source_version', 32);
            $table->string('attribution', 191);
            $table->char('source_checksum', 64)->nullable();
            $table->timestamps();
            $table->unique(['surah_number', 'verse_number']);
            $table->index(['surah_number', 'verse_number']);
            $table->index('juz');
        });
        Schema::create('tajweed_annotations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('quran_verse_id')->constrained('quran_verses')->cascadeOnDelete();
            $table->string('group_key', 64);
            $table->string('rule_key', 128);
            $table->unsignedInteger('start_offset');
            $table->unsignedInteger('end_offset');
            $table->string('source_version', 32);
            $table->string('source_reference', 191);
            $table->timestamps();
            $table->unique(['quran_verse_id', 'start_offset', 'end_offset', 'rule_key'], 'tajweed_annotation_span_unique');
            $table->index(['group_key', 'rule_key']);
        });
        Schema::create('ai_conversations', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_token', 64)->nullable();
            $table->string('locale', 8)->default('ar');
            $table->timestamp('expires_at')->nullable();
            $table->timestamps();
            $table->index(['user_id', 'updated_at']);
            $table->index(['guest_token', 'expires_at']);
        });
        Schema::create('ai_messages', function (Blueprint $table) {
            $table->id();
            $table->foreignId('ai_conversation_id')->constrained('ai_conversations')->cascadeOnDelete();
            $table->enum('role', ['user', 'assistant', 'system']);
            $table->text('body');
            $table->string('kind', 32)->default('platform');
            $table->string('provider', 64)->nullable();
            $table->unsignedSmallInteger('confidence_basis')->nullable();
            $table->timestamps();
            $table->index(['ai_conversation_id', 'created_at']);
        });
        Schema::create('ai_usage', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->string('guest_token', 64)->nullable();
            $table->string('owner_key', 80);
            $table->date('usage_date');
            $table->unsignedInteger('message_count')->default(0);
            $table->timestamps();
            $table->unique(['owner_key', 'usage_date'], 'ai_usage_owner_day_unique');
            $table->index(['guest_token', 'usage_date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage');
        Schema::dropIfExists('ai_messages');
        Schema::dropIfExists('ai_conversations');
        Schema::dropIfExists('tajweed_annotations');
        Schema::dropIfExists('quran_verses');
    }
};
