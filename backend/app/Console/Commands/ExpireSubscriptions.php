<?php

namespace App\Console\Commands;

use App\Models\Subscription;
use Illuminate\Console\Command;

class ExpireSubscriptions extends Command
{
      protected $signature = 'subscriptions:expire';

    protected $description = 'Mark expired subscriptions as expired';

    public function handle(): int
    {
        $count = Subscription::where('status', 'active')
            ->where('expires_at', '<=', now())
            ->update([
                'status' => 'expired',
            ]);

        $this->info("$count subscriptions expired successfully.");

        return self::SUCCESS;
    }
}
