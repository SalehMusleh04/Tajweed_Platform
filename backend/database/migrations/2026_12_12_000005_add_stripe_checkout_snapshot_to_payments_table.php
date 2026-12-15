<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('payments', function (Blueprint $table) {
            $table->foreignId('checkout_child_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->decimal('checkout_credits', 10, 2)->nullable();
            $table->unsignedTinyInteger('checkout_months')->nullable();
            $table->string('stripe_session_id', 191)->nullable()->unique();
        });
    }

    public function down(): void
    {
        if (DB::table('payments')->whereNotNull('checkout_child_id')->exists()) {
            throw new RuntimeException('Rollback would discard Stripe checkout history.');
        }
        Schema::table('payments', fn (Blueprint $table) => $table->dropForeign(['checkout_child_id']));
        Schema::table('payments', function (Blueprint $table) {
            $table->dropUnique(['stripe_session_id']);
            $table->dropColumn(['checkout_child_id','checkout_credits','checkout_months','stripe_session_id']);
        });
    }
};
