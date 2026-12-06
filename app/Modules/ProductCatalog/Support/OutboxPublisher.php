<?php

namespace App\Modules\ProductCatalog\Support;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Transactional outbox writer for ProductCatalog (PC-DEBT-I03).
 * Same contract as Inventory/Manufacturing OutboxPublisher.
 */
final class OutboxPublisher
{
    /**
     * @param  array<string, mixed>  $payload
     */
    public static function publish(
        string $tenantId,
        string $aggregateType,
        string $aggregateId,
        string $eventType,
        array $payload
    ): ?string {
        if (! Schema::hasTable('event_outbox')) {
            return null;
        }

        $eventId = (string) Str::uuid();

        DB::table('event_outbox')->insert([
            'event_id' => $eventId,
            'tenant_id' => $tenantId,
            'aggregate_type' => $aggregateType,
            'aggregate_id' => $aggregateId,
            'event_type' => $eventType,
            'payload' => json_encode($payload, JSON_THROW_ON_ERROR),
            'status' => 1,
            'retry_count' => 0,
            'created_at' => now(),
        ]);

        return $eventId;
    }
}
