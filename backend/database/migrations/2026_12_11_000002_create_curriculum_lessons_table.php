<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('curriculum_lessons', function (Blueprint $table) {
            $table->id();
            $table->foreignId('topic_id')->constrained()->restrictOnDelete()->restrictOnUpdate();
            $table->string('title');
            $table->boolean('is_active')->default(true);
            $table->timestamps();

            $table->unique(['topic_id', 'title']);
            $table->unique(['id', 'topic_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('curriculum_lessons');
    }
};
