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
                'name' => 'باقة البداية',
                'description' => 'اشتراك لمدة شهر واحد لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 20.000,
                'credits' => 20,
                'duration_months' => 1,
            ],
            [
                'name' => 'باقة التدرّج',
                'description' => 'اشتراك لمدة 3 أشهر لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 55.000,
                'credits' => 60,
                'duration_months' => 3,
            ],
            [
                'name' => 'باقة الإتقان',
                'description' => 'اشتراك لمدة 6 أشهر لتعلم القرآن الكريم والتجويد.',
                'price_jod' => 105.000,
                'credits' => 120,
                'duration_months' => 6,
            ],
        ];

        $canonicalPlans = [];
        foreach ($plans as $plan) {
            $canonicalPlans[$plan['duration_months']] = SubscriptionPlan::query()
                ->where('duration_months', $plan['duration_months'])
                ->where('is_active', true)
                ->first();
        }

        SubscriptionPlan::query()->whereIn('duration_months', [1, 3, 6, 12])->update(['is_active' => false]);

        foreach ($plans as $plan) {
            $subscriptionPlan = $canonicalPlans[$plan['duration_months']] ?? new SubscriptionPlan();
            $subscriptionPlan->fill($plan);
            $subscriptionPlan->is_active = true;
            $subscriptionPlan->save();
        }
    }
}
