<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plans = [
            [
                'name' => 'الباقة الشهرية',
                'description' => 'اشتراك لمدة شهر واحد لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 20.000,
                'credits' => 20,
                'duration_months' => 1,
            ],
            [
                'name' => 'الباقة الربع سنوية',
                'description' => 'اشتراك لمدة 3 أشهر لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 55.000,
                'credits' => 60,
                'duration_months' => 3,
            ],
            [
                'name' => 'الباقة نصف السنوية',
                'description' => 'اشتراك لمدة 6 أشهر لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 105.000,
                'credits' => 120,
                'duration_months' => 6,
            ],
            [
                'name' => 'الباقة السنوية',
                'description' => 'اشتراك لمدة 12 شهراً لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 200.000,
                'credits' => 240,
                'duration_months' => 12,
            ],
        ];

        foreach ($plans as $plan) {
            SubscriptionPlan::updateOrCreate(
                ['name' => $plan['name']],
                [
                    'description' => $plan['description'],
                    'price_jod' => $plan['price_jod'],
                    'credits' => $plan['credits'],
                    'duration_months' => $plan['duration_months'],
                    'is_active' => true,
                ]
            );
        }
    }
}
