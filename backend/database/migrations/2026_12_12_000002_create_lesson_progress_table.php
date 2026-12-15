<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('lesson_progress', function (Blueprint $table) {
            $table->id();
            $table->foreignId('booking_id')->unique()->constrained('bookings')->restrictOnDelete();
            $table->enum('understanding_level', ['needs_practice', 'good', 'excellent']);
            $table->enum('mastery_status', ['in_progress', 'mastered']);
            $table->text('teacher_notes')->nullable();
            $table->text('recommendations')->nullable();
            $table->timestamps();
        });
    }

    public function down(): void
    {
        if (DB::table('lesson_progress')->exists()) {
            throw new RuntimeException('Rollback would discard existing lesson progress reports.');
        }

        Schema::drop('lesson_progress');
    }
};
