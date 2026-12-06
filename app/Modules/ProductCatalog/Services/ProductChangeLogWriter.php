<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductChangeLog;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * PC-DEBT-H02 — append-only product domain change log.
 */
class ProductChangeLogWriter
{
    /**
     * @param  array<string, mixed>|null  $before
     * @param  array<string, mixed>|null  $after
     */
    public static function write(
        string $entityType,
        string $entityId,
        string $action,
        ?array $before = null,
        ?array $after = null,
        ?string $actorUserId = null,
    ): void {
        if (! Schema::hasTable('product_change_logs')) {
            return;
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        if (! $tenantId) {
            return;
        }

        ProductChangeLog::create([
            'product_change_log_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'entity_type' => $entityType,
            'entity_id' => $entityId,
            'action' => $action,
            'before_json' => $before,
            'after_json' => $after,
            'actor_user_id' => $actorUserId,
            'created_at' => now(),
        ]);
    }
}
