<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;
use App\Modules\ProductCatalog\Models\ProductVariant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/** Soft-delete restore / force-purge for product templates. */
trait ProductCatalogTemplateSoftDelete
{
    public function restoreTemplate(string $id): ProductTemplate
    {
        $template = ProductTemplate::onlyTrashed()->where('product_template_id', $id)->firstOrFail();
        $template->restore();
        $template->update([
            'updated_by' => $this->actorId(),
            'row_version' => ((int) ($template->row_version ?? 1)) + 1,
        ]);

        return $template->fresh(['category']);
    }

    public function forceDeleteTemplate(string $id): void
    {
        $template = ProductTemplate::onlyTrashed()->where('product_template_id', $id)->firstOrFail();
        $variantIds = ProductVariant::withTrashed()
            ->where('product_template_id', $template->product_template_id)
            ->pluck('product_variant_id');
        foreach ($variantIds as $vid) {
            $this->assertNoOpenDocumentOnVariant((string) $vid, true);
        }

        DB::transaction(function () use ($template) {
            ProductVariant::withTrashed()
                ->where('product_template_id', $template->product_template_id)
                ->get()
                ->each(function (ProductVariant $variant) {
                    if (Schema::hasTable('product_variant_attribute_values')) {
                        DB::table('product_variant_attribute_values')
                            ->where('product_variant_id', $variant->product_variant_id)
                            ->delete();
                    }
                    $variant->forceDelete();
                });
            $template->forceDelete();
        });
    }
}
