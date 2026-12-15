<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ExpireSubscriptions extends Command
{
      protected $signature = 'subscriptions:expire';

    protected $description = 'Mark expired subscriptions as expired';

    public function handle(): int
    {
        $count = 0;
        $cutoff = now();
        Subscription::where('status', 'active')->where('expires_at', '<=', $cutoff)
            ->chunkById(100, function ($subscriptions) use ($cutoff, &$count) {
                foreach ($subscriptions as $subscription) {
                    $count += DB::transaction(function () use ($subscription, $cutoff): int {
                        $record = Subscription::query()->lockForUpdate()->find($subscription->id);
                        if (! $record || $record->status !== 'active' || $record->expires_at->gt($cutoff)) {
                            return 0;
                        }
                        $record->status = 'expired';
                        $record->save();
                        return 1;
                    });
                }
            });

        $this->info("$count subscriptions expired successfully.");

        return self::SUCCESS;
    }
}
