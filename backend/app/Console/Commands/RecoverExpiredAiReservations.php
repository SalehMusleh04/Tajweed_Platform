<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

final class RecoverExpiredAiReservations extends Command
{
    protected $signature = 'ai:reservations:recover';

    protected $description = 'Release expired AI assistant reservations so retries can safely reserve again.';

    public function handle(): int
    {
        if (! DB::getSchemaBuilder()->hasTable('ai_interaction_reservations')) {
            $this->line('AI reservation table is not installed.');

            return self::SUCCESS;
        }
        $now = now();
        $cutoff = $now->copy()->subMinutes((int) config('ai_assistant.idempotency_ttl_minutes', 1440));
        $result = DB::transaction(function () use ($now, $cutoff): array {
            $released = DB::table('ai_interaction_reservations')->where('state', 'reserved')->where('lease_expires_at', '<=', $now)
                ->update(['state' => 'released', 'lease_token' => null, 'lease_expires_at' => null, 'response_payload' => null, 'updated_at' => $now]);

            // Keep committed rows as minimal idempotency tombstones so a late
            // retry cannot charge a previously successful interaction again.
            $expiredPayloads = DB::table('ai_interaction_reservations')->where('state', 'committed')
                ->where('updated_at', '<=', $cutoff)->whereNotNull('response_payload')
                ->update(['response_payload' => null]);

            // Completed (uncharged) and released attempts carry no quota ledger
            // value and can be removed after the same replay window.
            $prunedUncharged = DB::table('ai_interaction_reservations')->whereIn('state', ['completed', 'released'])
                ->where('updated_at', '<=', $cutoff)->delete();

            return ['released' => $released, 'expired_payloads' => $expiredPayloads, 'pruned_uncharged' => $prunedUncharged];
        });
        $this->info("Released {$result['released']} expired reservations; cleared {$result['expired_payloads']} expired response payloads; pruned {$result['pruned_uncharged']} old uncharged reservations.");

        return self::SUCCESS;
    }
}
