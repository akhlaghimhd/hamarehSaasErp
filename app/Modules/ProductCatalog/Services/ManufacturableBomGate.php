<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * PC-DEBT-D05 — when template is manufacturable and lifecycle is Active (2),
 * require at least one active BOM linked to one of its variants (finished_variant_id).
 *
 * If Manufacturing tables are absent, the gate is a no-op (module not deployed).
 */
class ManufacturableBomGate
{
    public const LIFECYCLE_ACTIVE = 2;

    /**
     * @throws \InvalidArgumentException
     */
    public static function assertAllowsActiveManufacturable(
        string $templateId,
        bool $isManufacturable,
        int $lifecycleStatus
    ): void {
        if (! $isManufacturable || $lifecycleStatus !== self::LIFECYCLE_ACTIVE) {
            return;
        }

        if (! Schema::hasTable('mfg_boms')) {
            return;
        }

        if (! Schema::hasColumn('mfg_boms', 'finished_variant_id')) {
            // Legacy BOM only on item_id — cannot enforce variant-level gate yet.
            return;
        }

        $variantIds = ProductVariant::query()
            ->where('product_template_id', $templateId)
            ->pluck('product_variant_id')
            ->all();

        if ($variantIds === []) {
            throw new \InvalidArgumentException(
                'برای فعال‌سازی محصول قابل‌ساخت، حداقل یک واحد فروش لازم است.'
            );
        }

        try {
            $q = DB::table('mfg_boms')
                ->whereIn('finished_variant_id', $variantIds)
                ->where('is_active', true);

            if (Schema::hasColumn('mfg_boms', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if (Schema::hasColumn('mfg_boms', 'status')) {
                // status: 1 Draft, 2 Approved, 3 Obsolete — require approved when column exists.
                $q->where('status', 2);
            }

            if (! $q->exists()) {
                throw new \InvalidArgumentException(
                    'محصول قابل‌ساخت بدون BOM تأییدشده و فعال قابل فعال‌سازی نیست.'
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
            // Schema drift — do not hard-fail catalog if BOM query cannot run.
        }
    }
}
