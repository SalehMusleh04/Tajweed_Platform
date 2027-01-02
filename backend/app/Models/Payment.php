<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Payment extends Model
{
    // Fixed checkout and reporting basis for USD subscription payments.
    public const JOD_PER_USD = '0.709';

    public static function usdPrice(string $jod): string
    {
        return bcadd(bcdiv($jod, self::JOD_PER_USD, 3), '0.005', 2);
    }

    public function amountInJod(): string
    {
        return $this->currency === 'USD'
            ? bcadd(bcmul($this->amount, self::JOD_PER_USD, 4), '0.0005', 3)
            : $this->amount;
    }

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:3',
            'checkout_credits' => 'decimal:2',
            'paid_at' => 'datetime',
        ];
    }

    public function payer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'payer_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function subscription(): BelongsTo
    {
        return $this->belongsTo(Subscription::class, 'subscription_id');
    }
}
