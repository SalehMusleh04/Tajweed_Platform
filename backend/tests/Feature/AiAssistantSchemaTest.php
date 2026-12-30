<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class AiAssistantSchemaTest extends TestCase
{
    use RefreshDatabase;

    public function test_phase_5b_schema_contains_only_the_required_context_and_durable_reservation_structures(): void
    {
        $this->assertContains('context_state', Schema::getColumnListing('ai_conversations'));
        $columns = Schema::getColumnListing('ai_interaction_reservations');
        foreach (['owner_key', 'usage_date', 'idempotency_key_hash', 'request_hash', 'state', 'lease_token', 'lease_expires_at', 'response_payload', 'user_id', 'conversation_id', 'guest_token'] as $column) {
            $this->assertContains($column, $columns);
        }

        $indexes = Schema::getIndexes('ai_interaction_reservations');
        $uniqueKeys = array_values(array_filter($indexes, static fn (array $index): bool => $index['unique']));
        $this->assertContains(['owner_key', 'idempotency_key_hash'], array_map(static fn (array $index): array => $index['columns'], $uniqueKeys));

        $foreignKeys = Schema::getForeignKeys('ai_interaction_reservations');
        $foreignColumns = array_column($foreignKeys, 'columns');
        $this->assertContains(['user_id'], $foreignColumns);
        $this->assertContains(['conversation_id'], $foreignColumns);
    }
}
