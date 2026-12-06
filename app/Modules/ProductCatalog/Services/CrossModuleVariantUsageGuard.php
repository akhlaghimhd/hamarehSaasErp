<?php

namespace App\Modules\ProductCatalog\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Block soft/hard delete of variants (and cascading template delete)
 * when referenced by downstream modules (PC-DEBT-H01).
 *
 * Each check is table-presence safe (Schema::hasTable) so modules
 * not yet migrated do not break ProductCatalog.
 */
class CrossModuleVariantUsageGuard
{
    /**
     * @throws \InvalidArgumentException
     */
    public static function assertSafeToRemove(string $variantId, bool $includeSoftDeletedDocs = false): void
    {
        self::assertNoOpenSalesOrders($variantId, $includeSoftDeletedDocs);
        self::assertNoPositiveStock($variantId);
        self::assertNoPricingItems($variantId);
        self::assertNoBomUsage($variantId);
        self::assertNoOpenPurchaseOrders($variantId, $includeSoftDeletedDocs);
    }

    private static function assertNoOpenSalesOrders(string $variantId, bool $includeSoftDeletedDocs): void
    {
        if (! Schema::hasTable('sales_order_lines') || ! Schema::hasTable('sales_orders')) {
            return;
        }

        try {
            $q = DB::table('sales_order_lines as sol')
                ->join('sales_orders as so', 'so.sales_order_id', '=', 'sol.sales_order_id')
                ->where('sol.product_variant_id', $variantId);

            if (Schema::hasColumn('sales_order_lines', 'deleted_at')) {
                $q->whereNull('sol.deleted_at');
            }
            if (! $includeSoftDeletedDocs && Schema::hasColumn('sales_orders', 'deleted_at')) {
                $q->whereNull('so.deleted_at');
            }
            if (Schema::hasColumn('sales_orders', 'status')) {
                // 1–3 treated as open/in-progress (existing ProductCatalog convention).
                $q->whereIn('so.status', [1, 2, 3]);
            }

            if ($q->exists()) {
                throw new \InvalidArgumentException(
                    'این واحد فروش روی سند فروش باز استفاده شده و قابل حذف/غیرفعال‌سازی نیست.'
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
            // Missing columns / schema drift — do not block catalog ops.
        }
    }

    private static function assertNoPositiveStock(string $variantId): void
    {
        if (! Schema::hasTable('inv_stock_balances')) {
            return;
        }
        if (! Schema::hasColumn('inv_stock_balances', 'product_variant_id')) {
            return;
        }

        try {
            $q = DB::table('inv_stock_balances')
                ->where('product_variant_id', $variantId);

            if (Schema::hasColumn('inv_stock_balances', 'qty_on_hand')) {
                $q->where('qty_on_hand', '>', 0);
            } elseif (Schema::hasColumn('inv_stock_balances', 'quantity')) {
                $q->where('quantity', '>', 0);
            } else {
                return;
            }

            if (Schema::hasColumn('inv_stock_balances', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }

            if ($q->exists()) {
                throw new \InvalidArgumentException(
                    'این واحد فروش موجودی انبار دارد و قابل حذف نیست.'
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
        }
    }

    private static function assertNoPricingItems(string $variantId): void
    {
        // Common W0 pricing table names — presence-checked.
        foreach (['pricing_items', 'price_list_items', 'product_prices'] as $table) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            if (! Schema::hasColumn($table, 'product_variant_id')) {
                continue;
            }
            try {
                $q = DB::table($table)->where('product_variant_id', $variantId);
                if (Schema::hasColumn($table, 'deleted_at')) {
                    $q->whereNull('deleted_at');
                }
                if ($q->exists()) {
                    throw new \InvalidArgumentException(
                        'این واحد فروش در فهرست قیمت استفاده شده و قابل حذف نیست.'
                    );
                }
            } catch (\InvalidArgumentException $e) {
                throw $e;
            } catch (\Throwable) {
            }
        }
    }

    private static function assertNoBomUsage(string $variantId): void
    {
        if (! Schema::hasTable('mfg_bom_items')) {
            return;
        }

        try {
            $q = DB::table('mfg_bom_items');
            // Support either product_variant_id or component_product_variant_id naming.
            if (Schema::hasColumn('mfg_bom_items', 'product_variant_id')) {
                $q->where('product_variant_id', $variantId);
            } elseif (Schema::hasColumn('mfg_bom_items', 'component_product_variant_id')) {
                $q->where('component_product_variant_id', $variantId);
            } else {
                return;
            }
            if (Schema::hasColumn('mfg_bom_items', 'deleted_at')) {
                $q->whereNull('deleted_at');
            }
            if ($q->exists()) {
                throw new \InvalidArgumentException(
                    'این واحد فروش در ساختار BOM تولید استفاده شده و قابل حذف نیست.'
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
        }
    }

    private static function assertNoOpenPurchaseOrders(string $variantId, bool $includeSoftDeletedDocs): void
    {
        if (! Schema::hasTable('purchase_order_items') || ! Schema::hasTable('purchase_orders')) {
            return;
        }
        if (! Schema::hasColumn('purchase_order_items', 'product_variant_id')) {
            return;
        }

        try {
            $q = DB::table('purchase_order_items as poi')
                ->join('purchase_orders as po', 'po.purchase_order_id', '=', 'poi.purchase_order_id')
                ->where('poi.product_variant_id', $variantId);

            if (Schema::hasColumn('purchase_order_items', 'deleted_at')) {
                $q->whereNull('poi.deleted_at');
            }
            if (! $includeSoftDeletedDocs && Schema::hasColumn('purchase_orders', 'deleted_at')) {
                $q->whereNull('po.deleted_at');
            }
            if (Schema::hasColumn('purchase_orders', 'status')) {
                $q->whereIn('po.status', [1, 2, 3]);
            }

            if ($q->exists()) {
                throw new \InvalidArgumentException(
                    'این واحد فروش روی سفارش خرید باز استفاده شده و قابل حذف نیست.'
                );
            }
        } catch (\InvalidArgumentException $e) {
            throw $e;
        } catch (\Throwable) {
        }
    }
}
