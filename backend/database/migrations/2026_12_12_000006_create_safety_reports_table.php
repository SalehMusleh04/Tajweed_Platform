<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('safety_reports', function (Blueprint $table) {
            $table->id();
            $table->foreignId('student_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('booking_id')->nullable()->constrained('bookings')->restrictOnDelete();
            $table->enum('category', ['conduct', 'lesson', 'safety']);
            $table->text('description');
            $table->timestamp('created_at');
        });
    }

    public function down(): void
    {
        if (DB::table('safety_reports')->exists()) {
            throw new RuntimeException('Rollback would discard confidential safety reports.');
        }
        Schema::drop('safety_reports');
    }
};
