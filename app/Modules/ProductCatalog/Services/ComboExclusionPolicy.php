<?php

namespace App\Modules\ProductCatalog\Services;

use App\Base\Context\TenantContext;
use App\Modules\ProductCatalog\Models\ProductTemplateComboExclusion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

/**
 * Forbidden attribute combinations per template (PC-DEBT-B04).
 */
class ComboExclusionPolicy
{
    public static function tableReady(): bool
    {
        return Schema::hasTable('product_template_combo_exclusions');
    }

    /**
     * @return list<string> fingerprints
     */
    public static function fingerprintsForTemplate(string $templateId): array
    {
        if (! self::tableReady()) {
            return [];
        }

        return ProductTemplateComboExclusion::query()
            ->where('product_template_id', $templateId)
            ->pluck('fingerprint')
            ->map(fn ($fp) => (string) $fp)
            ->all();
    }

    public static function isExcluded(string $templateId, array $valueIds): bool
    {
        if ($valueIds === []) {
            return false;
        }
        $fp = AttributeCombinationPolicy::fingerprint($valueIds);
        $set = array_fill_keys(self::fingerprintsForTemplate($templateId), true);

        return isset($set[$fp]);
    }

    /**
     * Replace exclusion set for a template.
     *
     * @param  list<array{value_ids: list<string>, note?: string|null}>  $rows
     * @return list<array{combo_exclusion_id: string, fingerprint: string, note: ?string}>
     */
    public static function syncTemplate(string $templateId, array $rows): array
    {
        if (! self::tableReady()) {
            throw new \InvalidArgumentException('جدول محدودیت ترکیب ویژگی در دسترس نیست.');
        }

        $tenantId = TenantContext::getInstance()->getTenantId();
        $actor = Auth::id() !== null ? (string) Auth::id() : null;

        ProductTemplateComboExclusion::query()
            ->where('product_template_id', $templateId)
            ->get()
            ->each(function (ProductTemplateComboExclusion $row) use ($actor) {
                $row->update([
                    'deleted_by' => $actor,
                    'row_version' => ((int) ($row->row_version ?? 1)) + 1,
                ]);
                $row->delete();
            });

        $out = [];
        $seen = [];
        foreach ($rows as $row) {
            $valueIds = $row['value_ids'] ?? [];
            if (! is_array($valueIds)) {
                continue;
            }
            $normalized = array_values(array_unique(array_map('strval', $valueIds)));
            sort($normalized);
            if ($normalized === []) {
                continue;
            }
            $fp = AttributeCombinationPolicy::fingerprint($normalized);
            if (isset($seen[$fp])) {
                continue;
            }
            $seen[$fp] = true;

            $model = ProductTemplateComboExclusion::create([
                'combo_exclusion_id' => (string) Str::uuid(),
                'tenant_id' => $tenantId,
                'product_template_id' => $templateId,
                'fingerprint' => $fp,
                'note' => isset($row['note']) ? (string) $row['note'] : null,
                'created_by' => $actor,
                'row_version' => 1,
            ]);
            $out[] = [
                'combo_exclusion_id' => $model->combo_exclusion_id,
                'fingerprint' => $model->fingerprint,
                'note' => $model->note,
            ];
        }

        return $out;
    }

    /**
     * @return list<array{combo_exclusion_id: string, fingerprint: string, note: ?string}>
     */
    public static function listForTemplate(string $templateId): array
    {
        if (! self::tableReady()) {
            return [];
        }

        return ProductTemplateComboExclusion::query()
            ->where('product_template_id', $templateId)
            ->orderBy('fingerprint')
            ->get()
            ->map(fn (ProductTemplateComboExclusion $r) => [
                'combo_exclusion_id' => $r->combo_exclusion_id,
                'fingerprint' => $r->fingerprint,
                'note' => $r->note,
            ])
            ->all();
    }
}
