<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTag;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** PC-DEBT-G04 — product tags + template assignment. */
class ProductTagService
{
    public function listTags(bool $onlyActive = true)
    {
        $q = ProductTag::query()->orderBy('name');
        if ($onlyActive) {
            $q->where('is_active', true);
        }

        return $q->get();
    }

    public function createTag(array $data): ProductTag
    {
        $tenantId = TenantContext::getInstance()->getTenantId();
        if (ProductTag::where('code', $data['code'])->exists()) {
            throw new \InvalidArgumentException('کد تگ تکراری است.');
        }

        return ProductTag::create([
            'product_tag_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'code' => $data['code'],
            'name' => $data['name'],
            'color_hex' => $data['color_hex'] ?? null,
            'is_active' => array_key_exists('is_active', $data) ? (bool) $data['is_active'] : true,
            'row_version' => 1,
        ]);
    }

    /**
     * @param  list<string>  $tagIds
     * @return list<array{product_tag_id: string, code: string, name: string}>
     */
    public function syncTemplateTags(string $templateId, array $tagIds): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();

        return DB::transaction(function () use ($tenantId, $templateId, $tagIds) {
            DB::table('product_template_tags')
                ->where('tenant_id', $tenantId)
                ->where('product_template_id', $templateId)
                ->delete();

            $tagIds = array_values(array_unique(array_filter($tagIds)));
            foreach ($tagIds as $tagId) {
                $exists = ProductTag::where('product_tag_id', $tagId)->exists();
                if (! $exists) {
                    throw new \InvalidArgumentException('تگ نامعتبر است.');
                }
                DB::table('product_template_tags')->insert([
                    'product_template_tag_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'product_tag_id' => $tagId,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->listTemplateTags($templateId);
        });
    }

    /** @return list<array{product_tag_id: string, code: string, name: string, color_hex: ?string}> */
    public function listTemplateTags(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId();

        $rows = DB::table('product_template_tags as ptt')
            ->join('product_tags as pt', 'pt.product_tag_id', '=', 'ptt.product_tag_id')
            ->where('ptt.tenant_id', $tenantId)
            ->where('ptt.product_template_id', $templateId)
            ->whereNull('pt.deleted_at')
            ->orderBy('pt.name')
            ->get(['pt.product_tag_id', 'pt.code', 'pt.name', 'pt.color_hex']);

        return $rows->map(fn ($r) => [
            'product_tag_id' => $r->product_tag_id,
            'code' => $r->code,
            'name' => $r->name,
            'color_hex' => $r->color_hex,
        ])->all();
    }
}
