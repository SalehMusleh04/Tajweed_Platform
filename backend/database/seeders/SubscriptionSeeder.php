<?php

namespace Database\Seeders;

use App\Models\SubscriptionPlan;
use App\Models\User;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class SubscriptionSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        $plan = SubscriptionPlan::where('duration_months', 1)
            ->firstOrFail();

        $parents = User::where('role', 'parent')->get();

        foreach ($parents as $parent) {
            $startsAt = now()->subDays(20)->startOfDay();

            $parent->subscriptions()->firstOrCreate(
                ['plan_id' => $plan->id],
                [
                    'credits_total' => $plan->credits,
                    'starts_at' => $startsAt,
                    'expires_at' => $startsAt->copy()
                        ->addMonthsNoOverflow($plan->duration_months),
                ]
            );
        }
    }
}
