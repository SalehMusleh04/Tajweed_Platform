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
        Schema::create('payments', function (Blueprint $table) {
            $table->id();

            $table->foreignId('payer_id')
                ->constrained('users')
                ->restrictOnDelete();

            $table->foreignId('plan_id')
                ->constrained('subscription_plans')
                ->restrictOnDelete();

            $table->foreignId('subscription_id')->nullable()
                ->constrained('subscriptions')
                ->restrictOnDelete();

            $table->decimal('amount', 10, 3);

            $table->char('currency', 3)->default('JOD');

            $table->string('payment_provider', 50)
                ->default('stripe');

            $table->string('transaction_reference', 191)
                ->nullable()
                ->unique();

            $table->enum('status', [
                'pending',
                'succeeded',
                'failed',
                'refunded',
                'cancelled'
            ])->default('pending');

            $table->dateTime('paid_at')->nullable();

            $table->timestamps();

            $table->index(['payer_id', 'created_at']);
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('payments');
    }
};
