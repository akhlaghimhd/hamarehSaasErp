<?php

namespace App\Modules\Inventory\Services;

use App\Base\Context\TenantContext;
use App\Modules\Inventory\Models\InvLocation;
use App\Modules\Inventory\Models\InvMovement;
use App\Modules\Inventory\Models\InvMovementLine;
use App\Modules\Inventory\Models\InvStockBalance;
use App\Modules\Inventory\Models\InvStockReservation;
use App\Modules\Inventory\Models\InvWarehouse;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Inventory W0+W1 — stock core + reservations + consume reservations.
 */
class InventoryService
{
    public function listWarehouses(?string $companyId = null)
    {
        $q = InvWarehouse::query()->orderBy('code');
        if ($companyId) {
            $q->where(function ($inner) use ($companyId) {
                $inner->where('company_id', $companyId)->orWhere('branch_id', $companyId);
            });
        }

        return $q->get();
    }

    public function createWarehouse(array $data): InvWarehouse
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $companyId = $data['company_id'] ?? null;
        $branchId = $data['branch_id'] ?? $companyId;

        if (! $branchId && ! $companyId) {
            throw new \InvalidArgumentException('شناسه شرکت یا شعبه الزامی است.');
        }

        if (InvWarehouse::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد انبار تکراری است.');
        }

        return InvWarehouse::create([
            'warehouse_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $companyId,
            'branch_id' => $branchId,
            'code' => $data['code'],
            'name' => $data['name'],
            'channel_partner_id' => $data['channel_partner_id'] ?? null,
            'is_bonded' => $data['is_bonded'] ?? false,
            'status' => array_key_exists('is_active', $data) && ! $data['is_active'] ? 0 : 1,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
    }

    public function updateWarehouse(string $id, array $data): InvWarehouse
    {
        $wh = InvWarehouse::where('warehouse_id', $id)->firstOrFail();

        if (isset($data['code']) && $data['code'] !== $wh->code) {
            if (InvWarehouse::where('code', $data['code'])->where('warehouse_id', '!=', $id)->exists()) {
                throw new \InvalidArgumentException('کد انبار تکراری است.');
            }
        }

        $payload = [
            'code' => $data['code'] ?? $wh->code,
            'name' => $data['name'] ?? $wh->name,
            'channel_partner_id' => array_key_exists('channel_partner_id', $data) ? $data['channel_partner_id'] : $wh->channel_partner_id,
            'row_version' => ((int) ($wh->row_version ?? 1)) + 1,
        ];

        if (array_key_exists('is_active', $data)) {
            $payload['is_active'] = (bool) $data['is_active'];
            $payload['status'] = $data['is_active'] ? 1 : 0;
        }

        $wh->update($payload);

        return $wh->fresh();
    }

    public function deleteWarehouse(string $id): void
    {
        $wh = InvWarehouse::where('warehouse_id', $id)->firstOrFail();
        if ($wh->locations()->exists()) {
            throw new \InvalidArgumentException('انبار دارای موقعیت است و قابل حذف نیست.');
        }
        $hasStock = InvStockBalance::where('warehouse_id', $id)
            ->where(function ($q) {
                $q->where('quantity_on_hand', '!=', 0)->orWhere('quantity_reserved', '!=', 0);
            })
            ->exists();
        if ($hasStock) {
            throw new \InvalidArgumentException('انبار دارای موجودی است و قابل حذف نیست.');
        }
        $wh->update(['row_version' => ((int) ($wh->row_version ?? 1)) + 1]);
        $wh->delete();
    }

    public function listLocations(?string $warehouseId = null)
    {
        $q = InvLocation::query()->orderBy('code');
        if ($warehouseId) {
            $q->where('warehouse_id', $warehouseId);
        }

        return $q->get();
    }

    public function createLocation(string $warehouseId, array $data): InvLocation
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $wh = InvWarehouse::where('warehouse_id', $warehouseId)->firstOrFail();

        if (InvLocation::where('warehouse_id', $warehouseId)->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد موقعیت در این انبار تکراری است.');
        }

        return InvLocation::create([
            'location_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'warehouse_id' => $wh->warehouse_id,
            'code' => $data['code'],
            'name' => $data['name'],
            'location_type' => (int) ($data['location_type'] ?? InvLocation::TYPE_STORAGE),
            'status' => 1,
            'is_active' => true,
            'row_version' => 1,
        ]);
    }

    public function listStockBalances(array $filters = [])
    {
        $q = InvStockBalance::query()->orderBy('product_variant_id');

        if (! empty($filters['company_id'])) {
            $q->where('company_id', $filters['company_id']);
        }
        if (! empty($filters['warehouse_id'])) {
            $q->where('warehouse_id', $filters['warehouse_id']);
        }
        if (! empty($filters['product_variant_id'])) {
            $q->where('product_variant_id', $filters['product_variant_id']);
        }

        return $q->get();
    }

    public function postMovement(array $data): InvMovement
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $type = (int) $data['movement_type'];
        $lines = $data['lines'] ?? [];

        if ($lines === []) {
            throw new \InvalidArgumentException('حداقل یک سطر حرکت الزامی است.');
        }

        return DB::transaction(function () use ($tenantId, $data, $type, $lines) {
            $movement = InvMovement::create([
                'movement_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'company_id' => $data['company_id'],
                'movement_number' => $data['movement_number'] ?? null,
                'movement_type' => $type,
                'status' => InvMovement::STATUS_POSTED,
                'source_document_type' => $data['source_document_type'] ?? null,
                'source_document_id' => $data['source_document_id'] ?? null,
                'notes' => $data['notes'] ?? null,
                'posted_at' => now(),
                'row_version' => 1,
            ]);

            $lineNo = 1;
            foreach ($lines as $line) {
                $qty = (float) $line['qty'];
                if ($qty == 0.0) {
                    throw new \InvalidArgumentException('مقدار سطر حرکت نمی‌تواند صفر باشد.');
                }

                $variantId = $line['product_variant_id'];
                $fromWh = $line['from_warehouse_id'] ?? null;
                $fromLoc = $line['from_location_id'] ?? null;
                $toWh = $line['to_warehouse_id'] ?? null;
                $toLoc = $line['to_location_id'] ?? null;
                $batchId = $line['batch_id'] ?? null;

                InvMovementLine::create([
                    'movement_line_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'movement_id' => $movement->movement_id,
                    'product_variant_id' => $variantId,
                    'qty' => abs($qty),
                    'from_warehouse_id' => $fromWh,
                    'from_location_id' => $fromLoc,
                    'to_warehouse_id' => $toWh,
                    'to_location_id' => $toLoc,
                    'batch_id' => $batchId,
                    'line_no' => $lineNo++,
                    'row_version' => 1,
                ]);

                match ($type) {
                    InvMovement::TYPE_RECEIPT => $this->applyDelta(
                        $data['company_id'], $toWh, $toLoc, $variantId, $batchId, abs($qty)
                    ),
                    InvMovement::TYPE_ISSUE => $this->applyDelta(
                        $data['company_id'], $fromWh, $fromLoc, $variantId, $batchId, -abs($qty)
                    ),
                    InvMovement::TYPE_TRANSFER => $this->applyTransfer(
                        $data['company_id'], $fromWh, $fromLoc, $toWh, $toLoc, $variantId, $batchId, abs($qty)
                    ),
                    InvMovement::TYPE_ADJUST => $this->applyAdjust(
                        $data['company_id'], $line, $variantId, $batchId, $qty
                    ),
                    default => throw new \InvalidArgumentException('نوع حرکت نامعتبر است.'),
                };
            }

            return $movement->load('lines');
        });
    }

    public function reserveForSalesOrder(array $payload): array
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $warehouseId = $payload['warehouse_id'] ?? null;
        $locationId = $payload['location_id'] ?? null;
        $companyId = $payload['company_id'] ?? null;
        $salesOrderId = $payload['sales_order_id'] ?? null;
        $lines = $payload['lines'] ?? [];

        if (! $warehouseId || ! $salesOrderId || $lines === []) {
            throw new \InvalidArgumentException('warehouse_id، sales_order_id و سطرها برای رزرو الزامی است.');
        }

        return DB::transaction(function () use ($tenantId, $warehouseId, $locationId, $companyId, $salesOrderId, $lines) {
            $created = [];

            foreach ($lines as $line) {
                $variantId = $line['product_variant_id'] ?? null;
                if (! $variantId) {
                    continue;
                }
                $qty = (float) $line['quantity'];
                if ($qty <= 0) {
                    continue;
                }

                $balanceQuery = InvStockBalance::query()
                    ->where('warehouse_id', $warehouseId)
                    ->where('product_variant_id', $variantId)
                    ->lockForUpdate();

                if ($locationId) {
                    $balanceQuery->where('location_id', $locationId);
                }

                $balances = $balanceQuery->orderBy('location_id')->get();
                $available = 0.0;
                foreach ($balances as $b) {
                    $available += (float) $b->quantity_on_hand - (float) $b->quantity_reserved;
                }

                if ($available + 0.00005 < $qty) {
                    throw new \InvalidArgumentException(
                        'موجودی قابل رزرو کافی نیست برای variant '.$variantId
                    );
                }

                $remaining = $qty;
                foreach ($balances as $b) {
                    if ($remaining <= 0) {
                        break;
                    }
                    $slot = (float) $b->quantity_on_hand - (float) $b->quantity_reserved;
                    if ($slot <= 0) {
                        continue;
                    }
                    $take = min($slot, $remaining);
                    $b->update([
                        'quantity_reserved' => (float) $b->quantity_reserved + $take,
                        'updated_at' => now(),
                        'row_version' => ((int) ($b->row_version ?? 1)) + 1,
                    ]);

                    $created[] = InvStockReservation::create([
                        'reservation_id' => (string) Str::uuid(),
                        'tenant_id' => $tenantId,
                        'company_id' => $companyId,
                        'warehouse_id' => $warehouseId,
                        'location_id' => $b->location_id,
                        'product_variant_id' => $variantId,
                        'qty_reserved' => $take,
                        'source_document_type' => 'sales_order',
                        'source_document_id' => $salesOrderId,
                        'source_line_id' => $line['line_id'] ?? null,
                        'status' => InvStockReservation::STATUS_ACTIVE,
                        'row_version' => 1,
                    ]);

                    $remaining -= $take;
                }
            }

            return $created;
        });
    }

    /**
     * Consume active reservations for a document: decrease on_hand and reserved; mark consumed.
     */
    public function consumeReservationsForDocument(string $sourceDocumentId, string $companyId): void
    {
        DB::transaction(function () use ($sourceDocumentId, $companyId) {
            $rows = InvStockReservation::query()
                ->where('source_document_id', $sourceDocumentId)
                ->where('status', InvStockReservation::STATUS_ACTIVE)
                ->lockForUpdate()
                ->get();

            foreach ($rows as $res) {
                $balance = InvStockBalance::query()
                    ->where('warehouse_id', $res->warehouse_id)
                    ->where('location_id', $res->location_id)
                    ->where('product_variant_id', $res->product_variant_id)
                    ->lockForUpdate()
                    ->first();

                if (! $balance) {
                    throw new \InvalidArgumentException('موجودی برای مصرف رزرو یافت نشد.');
                }

                $qty = (float) $res->qty_reserved;
                $newOnHand = (float) $balance->quantity_on_hand - $qty;
                $newReserved = (float) $balance->quantity_reserved - $qty;
                if ($newOnHand < -0.00005 || $newReserved < -0.00005) {
                    throw new \InvalidArgumentException('موجودی/رزرو کافی برای مصرف نیست.');
                }

                $balance->update([
                    'quantity_on_hand' => $newOnHand,
                    'quantity_reserved' => max(0, $newReserved),
                    'updated_at' => now(),
                    'row_version' => ((int) ($balance->row_version ?? 1)) + 1,
                ]);

                $res->update([
                    'status' => InvStockReservation::STATUS_CONSUMED,
                    'row_version' => ((int) ($res->row_version ?? 1)) + 1,
                ]);
            }
        });
    }

    private function applyAdjust(string $companyId, array $line, string $variantId, ?string $batchId, float $signedQty): void
    {
        if ($signedQty > 0) {
            $wh = $line['to_warehouse_id'] ?? $line['from_warehouse_id'] ?? null;
            $loc = $line['to_location_id'] ?? $line['from_location_id'] ?? null;
            if (! $wh || ! $loc) {
                throw new \InvalidArgumentException('انبار و موقعیت برای افزایش موجودی الزامی است.');
            }
            $this->applyDelta($companyId, $wh, $loc, $variantId, $batchId, $signedQty);

            return;
        }

        $wh = $line['from_warehouse_id'] ?? $line['to_warehouse_id'] ?? null;
        $loc = $line['from_location_id'] ?? $line['to_location_id'] ?? null;
        if (! $wh || ! $loc) {
            throw new \InvalidArgumentException('انبار و موقعیت مبدأ برای کاهش موجودی الزامی است.');
        }
        $this->applyDelta($companyId, $wh, $loc, $variantId, $batchId, $signedQty);
    }

    private function applyTransfer(
        string $companyId,
        ?string $fromWh,
        ?string $fromLoc,
        ?string $toWh,
        ?string $toLoc,
        string $variantId,
        ?string $batchId,
        float $qty
    ): void {
        if (! $fromWh || ! $toWh || ! $fromLoc || ! $toLoc) {
            throw new \InvalidArgumentException('انتقال نیازمند انبار و موقعیت مبدأ و مقصد است.');
        }
        $this->applyDelta($companyId, $fromWh, $fromLoc, $variantId, $batchId, -$qty);
        $this->applyDelta($companyId, $toWh, $toLoc, $variantId, $batchId, $qty);
    }

    private function applyDelta(
        string $companyId,
        ?string $warehouseId,
        ?string $locationId,
        string $variantId,
        ?string $batchId,
        float $delta
    ): void {
        if (! $warehouseId || ! $locationId) {
            throw new \InvalidArgumentException('انبار و موقعیت برای به‌روزرسانی موجودی الزامی است.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId();

        $q = InvStockBalance::query()
            ->where('warehouse_id', $warehouseId)
            ->where('location_id', $locationId)
            ->where('product_variant_id', $variantId);

        if ($batchId) {
            $q->where('batch_id', $batchId);
        } else {
            $q->whereNull('batch_id');
        }

        $balance = $q->lockForUpdate()->first();

        if (! $balance) {
            if ($delta < 0) {
                throw new \InvalidArgumentException('موجودی کافی نیست.');
            }
            InvStockBalance::create([
                'stock_balance_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'company_id' => $companyId,
                'warehouse_id' => $warehouseId,
                'location_id' => $locationId,
                'item_id' => null,
                'product_variant_id' => $variantId,
                'batch_id' => $batchId,
                'quantity_on_hand' => $delta,
                'quantity_reserved' => 0,
                'updated_at' => now(),
                'row_version' => 1,
            ]);

            return;
        }

        $newOnHand = (float) $balance->quantity_on_hand + $delta;
        if ($newOnHand < -0.00005) {
            throw new \InvalidArgumentException('موجودی کافی نیست.');
        }

        $balance->update([
            'quantity_on_hand' => $newOnHand,
            'updated_at' => now(),
            'row_version' => ((int) ($balance->row_version ?? 1)) + 1,
        ]);
    }
}
