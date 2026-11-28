<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('bookings', function (Blueprint $table) {
            $table->id();


            $table->foreignId('booked_by_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('student_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('lesson_id')
                ->constrained('lessons')
                ->restrictOnDelete();

            $table->foreignId('subscription_id')
                ->nullable()
                ->constrained('subscriptions')
                ->restrictOnDelete();
                
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->decimal('price_credits', 10, 2);
            $table->enum('status', [
                'reserved',
                'confirmed',
                'awaiting_approval',
                'completed',
                'cancelled',
                'disputed',
                'no_show'
            ])->default('reserved');
            $table->string('meeting_url',500)->nullable();
            $table->boolean('is_trial')->default(false);
            $table->dateTime('teacher_confirmed_at')->nullable();
            $table->dateTime('completed_at')->nullable();
            $table->dateTime('cancelled_at')->nullable();
            $table->foreignId('cancelled_by_id')
                ->nullable()
                ->constrained('users')
                ->restrictOnDelete();
            $table->text('cancellation_reason')->nullable();
            $table->enum('no_show_party', [
                'student',
                'teacher'
            ])->nullable();
            $table->decimal('cancellation_penalty_credits', 10, 2)
                ->default(0);
            $table->timestamps();
            $table->index(['lesson_id', 'starts_at']);
            $table->index(['student_id', 'starts_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('bookings');
    }
};
