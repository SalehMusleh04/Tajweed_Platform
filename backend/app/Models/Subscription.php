<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Subscription extends Model
{
    protected $appends = [
        'credits_available',
    ];
    protected function casts(): array
    {
        return [
            'credits_total' => 'decimal:2',
            'credits_reserved' => 'decimal:2',
            'credits_used' => 'decimal:2',
            'starts_at' => 'datetime',
            'expires_at' => 'datetime',
            'cancel_at' => 'datetime',
            'auto_renew' => 'boolean',
        ];
    }

    public function owner(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_id');
    }

    public function plan(): BelongsTo
    {
        return $this->belongsTo(SubscriptionPlan::class, 'plan_id');
    }

    public function bookings(): HasMany
    {
        return $this->hasMany(Booking::class, 'subscription_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'subscription_id');
    }

    protected function creditsAvailable(): Attribute
    {
        return Attribute::make(
            get: function () {
                $total = $this->credits_total;
                $reserved = $this->credits_reserved;
                $used = $this->credits_used;

                return bcsub(
                    bcsub($total, $reserved, 2),
                    $used,
                    2
                );
            }
        );
    }

    public function isActive(): bool
{
    return $this->status === 'active'
        && $this->starts_at->lte(now())
        && $this->expires_at->gt(now());
}
}
