<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Uniqueness of (template + ordered attribute value set) among active variants (PC-DEBT-B06).
 */
class AttributeCombinationPolicy
{
    /**
     * Normalize attribute_values payload to a sorted fingerprint of value UUIDs.
     *
     * @param  array<int, array<string, mixed>>  $lines
     * @return list<string>
     */
    public static function normalizeValueIds(array $lines): array
    {
        $seen = [];
        $valueIds = [];
        foreach ($lines as $line) {
            if (! is_array($line)) {
                continue;
            }
            $attrId = $line['product_attribute_id'] ?? null;
            $valId = $line['product_attribute_value_id'] ?? null;
            if (! $attrId || ! $valId || isset($seen[$attrId])) {
                continue;
            }
            $seen[(string) $attrId] = true;
            $valueIds[] = (string) $valId;
        }
        sort($valueIds);

        return array_values($valueIds);
    }

    public static function fingerprint(array $valueIds): string
    {
        return implode('|', $valueIds);
    }

    /**
     * @param  array<int, array<string, mixed>>  $lines
     *
     * @throws \InvalidArgumentException
     */
    public static function assertUniqueOnTemplate(
        string $templateId,
        array $lines,
        ?string $excludeVariantId = null
    ): void {
        if (! Schema::hasTable('product_variant_attribute_values')) {
            return;
        }

        $valueIds = self::normalizeValueIds($lines);
        if ($valueIds === []) {
            // No attribute set → SKU uniqueness only (handled elsewhere).
            return;
        }

        $fingerprint = self::fingerprint($valueIds);
        $count = count($valueIds);

        $candidateQuery = ProductVariant::query()
            ->where('product_template_id', $templateId)
            ->where('is_active', true);

        if ($excludeVariantId) {
            $candidateQuery->where('product_variant_id', '!=', $excludeVariantId);
        }

        $candidateIds = $candidateQuery->pluck('product_variant_id');
        if ($candidateIds->isEmpty()) {
            return;
        }

        $rows = DB::table('product_variant_attribute_values')
            ->whereIn('product_variant_id', $candidateIds->all())
            ->select(['product_variant_id', 'product_attribute_value_id'])
            ->get()
            ->groupBy('product_variant_id');

        foreach ($rows as $group) {
            $ids = $group->pluck('product_attribute_value_id')
                ->map(fn ($id) => (string) $id)
                ->sort()
                ->values()
                ->all();

            if (count($ids) === $count && self::fingerprint($ids) === $fingerprint) {
                throw new \InvalidArgumentException('ترکیب ویژگی‌های این واحد فروش تکراری است.');
            }
        }
    }

    /**
     * Whether an active variant on the template already owns this combination.
     *
     * @param  array<int, array<string, mixed>>  $lines
     */
    public static function existsOnTemplate(string $templateId, array $lines): bool
    {
        try {
            self::assertUniqueOnTemplate($templateId, $lines, null);

            return false;
        } catch (\InvalidArgumentException) {
            return true;
        }
    }
}
