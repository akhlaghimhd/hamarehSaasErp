<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplate;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/** PC-DEBT-G02 — multi-language name/description for templates. */
class ProductTemplateTranslationService
{
    /** @return list<array<string, mixed>> */
    public function listForTemplate(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_translations')) {
            return [];
        }

        return DB::table('product_template_translations')
            ->where('product_template_id', $templateId)
            ->orderBy('locale')
            ->get()
            ->map(fn ($r) => (array) $r)
            ->all();
    }

    /**
     * @param  list<array{locale: string, name: string, description?: string|null, short_description?: string|null}>  $rows
     * @return list<array<string, mixed>>
     */
    public function sync(string $templateId, array $rows): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();
        if (! Schema::hasTable('product_template_translations')) {
            throw new \RuntimeException('جدول ترجمه قالب هنوز migrate نشده است.');
        }
        $tenantId = TenantContext::getInstance()->getTenantId();

        return DB::transaction(function () use ($tenantId, $templateId, $rows) {
            DB::table('product_template_translations')->where('product_template_id', $templateId)->delete();

            foreach ($rows as $row) {
                $locale = strtolower(trim((string) ($row['locale'] ?? '')));
                $name = trim((string) ($row['name'] ?? ''));
                if ($locale === '' || $name === '') {
                    continue;
                }
                if (strlen($locale) > 16) {
                    throw new \InvalidArgumentException('کد زبان نامعتبر است.');
                }

                DB::table('product_template_translations')->insert([
                    'product_template_translation_id' => (string) Str::uuid(),
                    'tenant_id' => $tenantId,
                    'product_template_id' => $templateId,
                    'locale' => $locale,
                    'name' => mb_substr($name, 0, 200),
                    'description' => $row['description'] ?? null,
                    'short_description' => isset($row['short_description'])
                        ? mb_substr((string) $row['short_description'], 0, 500)
                        : null,
                    'created_at' => now(),
                    'updated_at' => now(),
                ]);
            }

            return $this->listForTemplate($templateId);
        });
    }
}
