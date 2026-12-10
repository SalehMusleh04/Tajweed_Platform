<?php

namespace Database\Seeders;

use App\Models\Payment;
use App\Models\Subscription;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class PaymentSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
     public function run(): void
    {
        $subscriptions = Subscription::with('plan')->get();

        foreach ($subscriptions as $subscription) {
            $reference = 'DEMO-SUB-' . $subscription->id;

            if (Payment::where('transaction_reference', $reference)->exists()) {
                continue;
            }

            $payment = new Payment();

            $payment->payer_id = $subscription->owner_id;
            $payment->plan_id = $subscription->plan_id;
            $payment->subscription_id = $subscription->id;
            $payment->amount = $subscription->plan->price_jod;
            $payment->currency = 'JOD';
            $payment->payment_provider = 'demo';
            $payment->transaction_reference = $reference;
            $payment->status = 'succeeded';
            $payment->paid_at = $subscription->starts_at;

            $payment->save();
        }
    }
}
