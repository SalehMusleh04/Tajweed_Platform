<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SubscriptionPlan extends Model
{
    /**
     * Keep the public plan label tied to its duration so every screen and
     * historical subscription uses the same name.
     */
    public function getNameAttribute($value): string
    {
        return self::canonicalNameForDuration((int) ($this->attributes['duration_months'] ?? 0))
            ?? (string) $value;
    }

    public static function canonicalNameForDuration(int $duration): ?string
    {
        return match ($duration) {
            1 => 'باقة البداية',
            3 => 'باقة التدرّج',
            6 => 'باقة الإتقان',
            default => null,
        };
    }

    public function scopeAvailableForCheckout(Builder $query): Builder
    {
        return $query->where('is_active', true)->whereIn('duration_months', [1, 3, 6])
            ->where('price_jod', '>', 0)->where('credits', '>', 0);
    }

    protected $fillable = [
        'name',
        'description',
        'price_jod',
        'credits',
        'duration_months',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'price_jod' => 'decimal:3',
            'credits' => 'decimal:2',
            'duration_months' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function subscriptions(): HasMany
    {
        return $this->hasMany(Subscription::class, 'plan_id');
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class, 'plan_id');
    }
}
