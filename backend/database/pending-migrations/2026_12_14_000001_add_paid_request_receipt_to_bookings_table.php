<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration {
    public function up(): void
    {
        Schema::table('bookings', function (Blueprint $table) {
            $table->uuid('paid_request_id')->nullable();
            $table->char('paid_request_fingerprint', 64)->nullable();
            // Keep the receipt first so MariaDB retains the separate booked_by foreign-key index.
            $table->unique(['paid_request_id', 'booked_by_id'], 'bookings_paid_request_unique');
        });
    }

    public function down(): void
    {
        if (\Illuminate\Support\Facades\DB::table('bookings')->whereNotNull('paid_request_id')->exists()) {
            throw new RuntimeException('Rollback would discard paid booking retry receipts.');
        }
        Schema::table('bookings', function (Blueprint $table) {
            $table->dropUnique('bookings_paid_request_unique');
            $table->dropColumn(['paid_request_id', 'paid_request_fingerprint']);
        });
    }
};
