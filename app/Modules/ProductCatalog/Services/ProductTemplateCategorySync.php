<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductCategory;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductTemplateCategory;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Many-to-many template categories + primary (PC-DEBT-G03).
 * product_templates.product_category_id stays denormalized primary.
 */
class ProductTemplateCategorySync
{
    public static function tableReady(): bool
    {
        return Schema::hasTable('product_template_categories');
    }

    /**
     * @return list<array{product_category_id: string, is_primary: bool, code: ?string, name: ?string}>
     */
    public static function listForTemplate(string $templateId): array
    {
        if (! self::tableReady()) {
            return [];
        }

        return ProductTemplateCategory::query()
            ->with('category')
            ->where('product_template_id', $templateId)
            ->orderByDesc('is_primary')
            ->orderBy('created_at')
            ->get()
            ->map(fn (ProductTemplateCategory $row) => [
                'product_category_id' => $row->product_category_id,
                'is_primary' => (bool) $row->is_primary,
                'code' => $row->category?->code,
                'name' => $row->category?->name,
            ])
            ->all();
    }

    /**
     * Replace category links for a template.
     * Exactly one primary is required when the list is non-empty.
     *
     * @param  list<array{product_category_id: string, is_primary?: bool}>  $rows
     * @return list<array{product_category_id: string, is_primary: bool, code: ?string, name: ?string}>
     */
    public static function sync(string $templateId, array $rows, ?string $actorId = null): array
    {
        if (! self::tableReady()) {
            throw new \InvalidArgumentException('جدول ارتباط دسته قالب در دسترس نیست.');
        }

        $template = ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        $tenantId = TenantContext::getInstance()->getTenantId() ?? $template->tenant_id;
        $actor = $actorId ?? (Auth::id() !== null ? (string) Auth::id() : null);

        $normalized = [];
        $seen = [];
        foreach ($rows as $row) {
            $catId = isset($row['product_category_id']) ? (string) $row['product_category_id'] : '';
            if ($catId === '' || isset($seen[$catId])) {
                continue;
            }
            ProductCategory::where('product_category_id', $catId)->firstOrFail();
            $seen[$catId] = true;
            $normalized[] = [
                'product_category_id' => $catId,
                'is_primary' => (bool) ($row['is_primary'] ?? false),
            ];
        }

        if ($normalized !== []) {
            $primaryCount = count(array_filter($normalized, fn ($r) => $r['is_primary']));
            if ($primaryCount === 0) {
                $normalized[0]['is_primary'] = true;
            } elseif ($primaryCount > 1) {
                $found = false;
                foreach ($normalized as $i => $r) {
                    if ($r['is_primary'] && ! $found) {
                        $found = true;
                    } else {
                        $normalized[$i]['is_primary'] = false;
                    }
                }
            }
        }

        ProductTemplateCategory::query()
            ->where('product_template_id', $templateId)
            ->get()
            ->each(function (ProductTemplateCategory $row) use ($actor) {
                $row->update([
                    'deleted_by' => $actor,
                    'row_version' => ((int) ($row->row_version ?? 1)) + 1,
                ]);
                $row->delete();
            });

        $primaryId = null;
        foreach ($normalized as $row) {
            ProductTemplateCategory::create([
                'product_template_category_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_template_id' => $templateId,
                'product_category_id' => $row['product_category_id'],
                'is_primary' => $row['is_primary'],
                'created_by' => $actor,
                'row_version' => 1,
            ]);
            if ($row['is_primary']) {
                $primaryId = $row['product_category_id'];
            }
        }

        // Denormalize primary onto product_templates.product_category_id
        $template->update([
            'product_category_id' => $primaryId,
            'updated_by' => $actor,
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ]);

        return self::listForTemplate($templateId);
    }

    /** Ensure primary link exists when only product_category_id is set (create/update). */
    public static function ensurePrimary(string $templateId, ?string $categoryId, ?string $actorId = null): void
    {
        if (! self::tableReady() || $categoryId === null || $categoryId === '') {
            return;
        }

        $existing = ProductTemplateCategory::query()
            ->where('product_template_id', $templateId)
            ->where('product_category_id', $categoryId)
            ->first();

        if ($existing) {
            if (! $existing->is_primary) {
                ProductTemplateCategory::query()
                    ->where('product_template_id', $templateId)
                    ->where('is_primary', true)
                    ->update(['is_primary' => false]);
                $existing->update([
                    'is_primary' => true,
                    'updated_by' => $actorId,
                    'row_version' => ((int) ($existing->row_version ?? 1)) + 1,
                ]);
            }

            return;
        }

        ProductTemplateCategory::query()
            ->where('product_template_id', $templateId)
            ->where('is_primary', true)
            ->update(['is_primary' => false]);

        $tenantId = TenantContext::getInstance()->getTenantId();
        ProductTemplateCategory::create([
            'product_template_category_id' => (string) Str::uuid(),
            'tenant_id' => $tenantId,
            'product_template_id' => $templateId,
            'product_category_id' => $categoryId,
            'is_primary' => true,
            'created_by' => $actorId,
            'row_version' => 1,
        ]);
    }
}
