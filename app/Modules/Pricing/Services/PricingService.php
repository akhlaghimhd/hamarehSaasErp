<?php

namespace App\Modules\Pricing\Services;

use App\Base\Context\TenantContext;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Pricing\Models\PriceListItem;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

class PricingService
{
    public function listPriceLists(?string $companyId = null, bool $onlyTrashed = false)
    {
        if (! $companyId) {
            throw new \InvalidArgumentException('شناسه شرکت برای فهرست لیست قیمت الزامی است.');
        }

        $q = PriceList::query()->where('company_id', $companyId);

        if ($onlyTrashed) {
            $q->onlyTrashed();
        }

        return $q->orderByDesc('is_default')
            ->orderBy('code')
            ->get();
    }

    public function createPriceList(array $data): PriceList
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (PriceList::where('company_id', $data['company_id'])->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد لیست قیمت در این شرکت تکراری است.');
        }

        if (! empty($data['is_default'])) {
            $this->clearDefaultForCompany($data['company_id']);
        }

        return PriceList::create([
            'price_list_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'company_id' => $data['company_id'],
            'code' => $data['code'],
            'name' => $data['name'],
            'currency_code' => $data['currency_code'],
            'valid_from' => $data['valid_from'] ?? null,
            'valid_to' => $data['valid_to'] ?? null,
            'is_default' => (bool) ($data['is_default'] ?? false),
            'status' => (int) ($data['status'] ?? 1),
            'row_version' => 1,
        ]);
    }

    public function updatePriceList(string $priceListId, array $data): PriceList
    {
        $list = PriceList::where('price_list_id', $priceListId)->firstOrFail();

        if (array_key_exists('code', $data) && $data['code'] !== $list->code) {
            $dup = PriceList::where('company_id', $list->company_id)
                ->where('code', $data['code'])
                ->where('price_list_id', '!=', $priceListId)
                ->exists();
            if ($dup) {
                throw new \InvalidArgumentException('کد لیست قیمت در این شرکت تکراری است.');
            }
        }

        if (! empty($data['is_default'])) {
            $this->clearDefaultForCompany((string) $list->company_id, $priceListId);
        }

        $payload = [
            'row_version' => ((int) ($list->row_version ?? 1)) + 1,
        ];
        foreach (['code', 'name', 'currency_code', 'valid_from', 'valid_to'] as $k) {
            if (array_key_exists($k, $data)) {
                $payload[$k] = $data[$k];
            }
        }
        if (array_key_exists('is_default', $data)) {
            $payload['is_default'] = (bool) $data['is_default'];
        }
        if (array_key_exists('status', $data)) {
            $payload['status'] = (int) $data['status'];
            if ((int) $data['status'] !== 1) {
                $payload['is_default'] = false;
            }
        }

        $list->update($payload);

        return $list->fresh();
    }

    public function softDeletePriceList(string $priceListId): void
    {
        $list = PriceList::where('price_list_id', $priceListId)->firstOrFail();
        if ($list->is_default) {
            $list->update([
                'is_default' => false,
                'status' => 0,
                'row_version' => ((int) ($list->row_version ?? 1)) + 1,
            ]);
        }
        $list->delete();
    }

    public function restorePriceList(string $priceListId): PriceList
    {
        $list = PriceList::onlyTrashed()->where('price_list_id', $priceListId)->firstOrFail();
        $list->restore();
        $list->update([
            'status' => 1,
            'row_version' => ((int) ($list->row_version ?? 1)) + 1,
        ]);

        return $list->fresh();
    }

    private function clearDefaultForCompany(string $companyId, ?string $exceptId = null): void
    {
        $q = PriceList::where('company_id', $companyId)->where('is_default', true);
        if ($exceptId) {
            $q->where('price_list_id', '!=', $exceptId);
        }
        $q->get()->each(function (PriceList $pl) {
            $pl->update([
                'is_default' => false,
                'row_version' => ((int) ($pl->row_version ?? 1)) + 1,
            ]);
        });
    }

    /**
     * Quantity-break items for a price list.
     * Prefer productTemplateId (one short UUID) over shipping hundreds of variant IDs.
     *
     * @param  array<int, string>|null  $variantIds
     */
    public function listItems(string $priceListId, ?array $variantIds = null, ?string $productTemplateId = null): Collection
    {
        $list = PriceList::where('price_list_id', $priceListId)->firstOrFail();

        $q = PriceListItem::query()
            ->where('price_list_id', $list->price_list_id)
            ->orderBy('product_variant_id')
            ->orderBy('min_qty');

        if ($productTemplateId) {
            $q->whereIn('product_variant_id', function ($sub) use ($productTemplateId) {
                $sub->select('product_variant_id')
                    ->from('product_variants')
                    ->where('product_template_id', $productTemplateId)
                    ->whereNull('deleted_at');
            });
        } elseif ($variantIds !== null && count($variantIds) > 0) {
            $q->whereIn('product_variant_id', $variantIds);
        }

        return $q->get();
    }

    public function addItem(string $priceListId, array $data): PriceListItem
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $list = PriceList::where('price_list_id', $priceListId)->firstOrFail();

        $minQty = $data['min_qty'] ?? 1;
        $uom = $data['uom_code'];

        $existing = PriceListItem::query()
            ->where('price_list_id', $list->price_list_id)
            ->where('product_variant_id', $data['product_variant_id'])
            ->where('uom_code', $uom)
            ->where('min_qty', $minQty)
            ->first();

        if ($existing) {
            $existing->unit_price = $data['unit_price'];
            $existing->save();

            return $existing->fresh();
        }

        return PriceListItem::create([
            'price_list_item_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'price_list_id' => $list->price_list_id,
            'product_variant_id' => $data['product_variant_id'],
            'uom_code' => $uom,
            'min_qty' => $minQty,
            'unit_price' => $data['unit_price'],
            'created_at' => now(),
        ]);
    }

    public function resolvePrice(
        string $companyId,
        string $productVariantId,
        float $qty = 1,
        ?string $priceListId = null,
        ?string $uomCode = null
    ): array {
        $listQuery = PriceList::query()
            ->where('company_id', $companyId)
            ->where('status', 1);

        if ($priceListId) {
            $listQuery->where('price_list_id', $priceListId);
        } else {
            $listQuery->where('is_default', true);
        }

        $list = $listQuery->first();
        if (! $list) {
            $list = PriceList::where('company_id', $companyId)->where('status', 1)->orderBy('code')->first();
        }

        if (! $list) {
            throw new \InvalidArgumentException('لیست قیمت فعالی برای این شرکت یافت نشد.');
        }

        if ((string) $list->company_id !== (string) $companyId) {
            throw new \InvalidArgumentException('لیست قیمت متعلق به این شرکت نیست.');
        }

        $itemQuery = PriceListItem::query()
            ->where('price_list_id', $list->price_list_id)
            ->where('product_variant_id', $productVariantId)
            ->where('min_qty', '<=', $qty)
            ->orderByDesc('min_qty');

        if ($uomCode) {
            $itemQuery->where('uom_code', $uomCode);
        }

        $item = $itemQuery->first();
        if (! $item) {
            throw new \InvalidArgumentException('قیمت برای این Variant در لیست یافت نشد.');
        }

        return [
            'price_list_id' => $list->price_list_id,
            'price_list_code' => $list->code,
            'company_id' => $list->company_id,
            'product_variant_id' => $productVariantId,
            'uom_code' => $item->uom_code,
            'min_qty' => $item->min_qty,
            'unit_price' => $item->unit_price,
            'currency_code' => $list->currency_code,
        ];
    }
}
