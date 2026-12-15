<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('email')->nullable()->change();
            $table->string('password')->nullable()->change();
            $table->string('parent_pin')->nullable();
            $table->enum('verification_status', ['not_submitted', 'pending', 'approved', 'rejected'])->nullable();
            $table->text('rejection_reason')->nullable();
            $table->timestamp('guardian_declared_at')->nullable();
            $table->foreignId('verified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('verified_at')->nullable();
        });
    }

    public function down(): void
    {
        $used = DB::table('users')->whereNull('email')->orWhereNull('password')
            ->orWhereNotNull('parent_pin')->orWhereNotNull('verification_status')->orWhereNotNull('rejection_reason')
            ->orWhereNotNull('guardian_declared_at')->orWhereNotNull('verified_by')->orWhereNotNull('verified_at');

        if ($used->exists()) {
            throw new RuntimeException('Rollback would discard parent verification data or invalidate nullable credentials.');
        }

        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['verified_by']);
        });

        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn(['parent_pin', 'verification_status', 'rejection_reason',
                'guardian_declared_at', 'verified_by', 'verified_at']);
            $table->string('email')->change();
            $table->string('password')->change();
        });
    }
};
