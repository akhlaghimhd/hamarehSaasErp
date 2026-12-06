<?php

namespace App\Modules\ProductCatalog\Services;

use App\Modules\ProductCatalog\Models\ProductTemplate;

trait ProductCatalogServiceG03
{
    public function listTemplateCategories(string $templateId): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return ProductTemplateCategorySync::listForTemplate($templateId);
    }

    public function syncTemplateCategories(string $templateId, array $rows): array
    {
        ProductTemplate::where('product_template_id', $templateId)->firstOrFail();

        return ProductTemplateCategorySync::sync($templateId, $rows, $this->actorId());
    }
}
