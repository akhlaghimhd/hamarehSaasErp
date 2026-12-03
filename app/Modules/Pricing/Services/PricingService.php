<?php

namespace App\Modules\Pricing\Services;

use App\Base\Context\TenantContext;
use App\Modules\Pricing\Models\PriceList;
use App\Modules\Pricing\Models\PriceListItem;
use Illuminate\Support\Str;

class PricingService
{
    public function listPriceLists(?string $companyId = null)
    {
        $q = PriceList::query()->orderBy('code');
        if ($companyId) {
            $q->where('company_id', $companyId);
        }

        return $q->get();
    }

    public function createPriceList(array $data): PriceList
    {
        $tenantId = TenantContext::getInstance()->getTenantId();

        if (PriceList::where('company_id', $data['company_id'])->where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد لیست قیمت در این شرکت تکراری است.');
        }

        if (! empty($data['is_default'])) {
            PriceList::where('company_id', $data['company_id'])
                ->where('is_default', true)
                ->get()
                ->each(function (PriceList $pl) {
                    $pl->update([
                        'is_default' => false,
                        'row_version' => ((int) ($pl->row_version ?? 1)) + 1,
                    ]);
                });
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

    public function addItem(string $priceListId, array $data): PriceListItem
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        $list = PriceList::where('price_list_id', $priceListId)->firstOrFail();

        return PriceListItem::create([
            'price_list_item_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'price_list_id' => $list->price_list_id,
            'product_variant_id' => $data['product_variant_id'],
            'uom_code' => $data['uom_code'],
            'min_qty' => $data['min_qty'] ?? 1,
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
            'product_variant_id' => $productVariantId,
            'uom_code' => $item->uom_code,
            'min_qty' => $item->min_qty,
            'unit_price' => $item->unit_price,
            'currency_code' => $list->currency_code,
        ];
    }
}
