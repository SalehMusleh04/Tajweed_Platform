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
        Schema::create('subscriptions', function (Blueprint $table) {
            $table->id();
            $table->foreignId('owner_id')->constrained('users')->restrictOnDelete();
            $table->foreignId('plan_id')->constrained('subscription_plans')->restrictOnDelete();
            $table->decimal('credits_total', 10, 2);
            $table->decimal('credits_reserved', 10, 2)->default(0);
            $table->decimal('credits_used', 10, 2)->default(0);
            $table->dateTime('starts_at');
            $table->dateTime('expires_at');
            $table->enum('status', [
                'active',
                'expired',
                'cancelled'
            ])->default('active');
            $table->timestamps();
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('subscriptions');
    }
};
