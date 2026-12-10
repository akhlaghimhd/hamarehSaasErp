<?php

use App\Modules\ProductCatalog\Controllers\ProductCatalogController;
use App\Modules\ProductCatalog\Controllers\ProductBundleController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogApprovalController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogAuditController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogCompanyOverlayController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogCompanyScopeController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogExportController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogGenerateController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogImportController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogKindController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogManufacturingLinkController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogMediaController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogOfferingController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogPlanningController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogPricingLinkController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogShareController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogSpecController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogTagController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogTranslationController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogUomController;
use App\Modules\ProductCatalog\Controllers\ProductCatalogValuationController;
use App\Modules\ProductCatalog\Controllers\ProductVariantImageController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {

    Route::get('fulfillment-profiles', [ProductCatalogController::class, 'fulfillmentProfilesIndex'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('uom-codes', [ProductCatalogController::class, 'uomCodesIndex'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('uom-convert', [ProductCatalogUomController::class, 'convert'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('tax-categories', [ProductCatalogController::class, 'taxCategoriesIndex'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('valuation-methods', [ProductCatalogValuationController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('product-kinds', [ProductCatalogKindController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('offering-metadata', [ProductCatalogOfferingController::class, 'metadataCatalogs'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('planning-strategies', [ProductCatalogPlanningController::class, 'strategies'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('media-catalog', [ProductCatalogMediaController::class, 'catalog'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('approval-statuses', [ProductCatalogApprovalController::class, 'statuses'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('catalog-share-modes', [ProductCatalogShareController::class, 'modes'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('change-logs', [ProductCatalogAuditController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('tags', [ProductCatalogTagController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');
    Route::post('tags', [ProductCatalogTagController::class, 'store'])
        ->middleware('permission:product-catalog.template.update');
    Route::get('templates/{productTemplateId}/tags', [ProductCatalogTagController::class, 'templateTagsIndex'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/tags', [ProductCatalogTagController::class, 'templateTagsSync'])
        ->middleware('permission:product-catalog.template.update');

    Route::get('categories', [ProductCatalogController::class, 'categoriesIndex'])
        ->middleware('permission:product-catalog.category.view');
    Route::post('categories', [ProductCatalogController::class, 'categoriesStore'])
        ->middleware('permission:product-catalog.category.create');
    Route::put('categories/{productCategoryId}', [ProductCatalogController::class, 'categoriesUpdate'])
        ->middleware('permission:product-catalog.category.update');
    Route::delete('categories/{productCategoryId}', [ProductCatalogController::class, 'categoriesDestroy'])
        ->middleware('permission:product-catalog.category.delete');

    Route::get('templates', [ProductCatalogController::class, 'templatesIndex'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('templates/export.csv', [ProductCatalogExportController::class, 'templatesCsv'])
        ->middleware('permission:product-catalog.template.view');
    Route::post('templates/import.csv', [ProductCatalogImportController::class, 'templatesCsv'])
        ->middleware('permission:product-catalog.template.create');
    Route::post('templates', [ProductCatalogController::class, 'templatesStore'])
        ->middleware('permission:product-catalog.template.create');
    Route::get('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesShow'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesUpdate'])
        ->middleware('permission:product-catalog.template.update');
    Route::delete('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesDestroy'])
        ->middleware('permission:product-catalog.template.delete');
    Route::post('templates/{productTemplateId}/restore', [ProductCatalogController::class, 'templatesRestore'])
        ->middleware('permission:product-catalog.template.update');
    Route::delete('templates/{productTemplateId}/force', [ProductCatalogController::class, 'templatesForceDestroy'])
        ->middleware('permission:product-catalog.template.delete');

    Route::get('templates/{productTemplateId}/specs', [ProductCatalogSpecController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/specs', [ProductCatalogSpecController::class, 'sync'])
        ->middleware('permission:product-catalog.template.update');

    Route::get('templates/{productTemplateId}/translations', [ProductCatalogTranslationController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/translations', [ProductCatalogTranslationController::class, 'sync'])
        ->middleware('permission:product-catalog.template.update');

    Route::get('templates/{productTemplateId}/company-scopes', [ProductCatalogCompanyScopeController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/company-scopes', [ProductCatalogCompanyScopeController::class, 'sync'])
        ->middleware('permission:product-catalog.template.update');

    Route::post('templates/{productTemplateId}/mark-shared', [ProductCatalogShareController::class, 'markShared'])
        ->middleware('permission:product-catalog.template.update');
    Route::get('templates/{productTemplateId}/extensions', [ProductCatalogShareController::class, 'listExtensions'])
        ->middleware('permission:product-catalog.template.view');
    Route::post('templates/{productTemplateId}/extensions', [ProductCatalogShareController::class, 'createExtension'])
        ->middleware('permission:product-catalog.template.create');

    Route::get('templates/{productTemplateId}/manufacturing-summary', [ProductCatalogManufacturingLinkController::class, 'summary'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('templates/{productTemplateId}/bom-versions', [ProductCatalogManufacturingLinkController::class, 'bomVersions'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('bom-versions/{bomId}/components', [ProductCatalogManufacturingLinkController::class, 'bomComponents'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('templates/{productTemplateId}/production-orders', [ProductCatalogManufacturingLinkController::class, 'productionOrders'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('templates/{productTemplateId}/pricing-summary', [ProductCatalogPricingLinkController::class, 'summary'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('templates/{productTemplateId}/price-lines', [ProductCatalogPricingLinkController::class, 'lines'])
        ->middleware('permission:product-catalog.template.view');
    Route::get('templates/{productTemplateId}/quantity-breaks', [ProductCatalogPricingLinkController::class, 'quantityBreaks'])
        ->middleware('permission:product-catalog.template.view');

    Route::post('templates/{productTemplateId}/request-approval', [ProductCatalogApprovalController::class, 'requestApproval'])
        ->middleware('permission:product-catalog.template.update');
    Route::post('templates/{productTemplateId}/approve', [ProductCatalogApprovalController::class, 'approve'])
        ->middleware('permission:product-catalog.template.update');
    Route::post('templates/{productTemplateId}/reject', [ProductCatalogApprovalController::class, 'reject'])
        ->middleware('permission:product-catalog.template.update');

    Route::get('variants', [ProductCatalogController::class, 'variantsIndex'])
        ->middleware('permission:product-catalog.variant.view');
    Route::post('templates/{productTemplateId}/variants', [ProductCatalogController::class, 'variantsStore'])
        ->middleware('permission:product-catalog.variant.create');
    Route::put('variants/{productVariantId}', [ProductCatalogController::class, 'variantsUpdate'])
        ->middleware('permission:product-catalog.variant.update');
    Route::delete('variants/{productVariantId}', [ProductCatalogController::class, 'variantsDestroy'])
        ->middleware('permission:product-catalog.variant.delete');
    Route::post('variants/{productVariantId}/restore', [ProductCatalogController::class, 'variantsRestore'])
        ->middleware('permission:product-catalog.variant.update');
    Route::delete('variants/{productVariantId}/force', [ProductCatalogController::class, 'variantsForceDestroy'])
        ->middleware('permission:product-catalog.variant.delete');

    Route::get('variants/{productVariantId}/company-overlays', [ProductCatalogCompanyOverlayController::class, 'index'])
        ->middleware('permission:product-catalog.variant.view');
    Route::put('variants/{productVariantId}/company-overlays', [ProductCatalogCompanyOverlayController::class, 'upsert'])
        ->middleware('permission:product-catalog.variant.update');
    Route::delete('variants/{productVariantId}/company-overlays/{companyId}', [ProductCatalogCompanyOverlayController::class, 'destroy'])
        ->middleware('permission:product-catalog.variant.update');
    Route::get('variants/{productVariantId}/effective-codes', [ProductCatalogCompanyOverlayController::class, 'resolve'])
        ->middleware('permission:product-catalog.variant.view');

    Route::get('attributes', [ProductCatalogController::class, 'attributesIndex'])
        ->middleware('permission:product-catalog.attribute.view');
    Route::post('attributes', [ProductCatalogController::class, 'attributesStore'])
        ->middleware('permission:product-catalog.attribute.create');
    Route::post('attributes/{productAttributeId}/values', [ProductCatalogController::class, 'attributeValuesStore'])
        ->middleware('permission:product-catalog.attribute.create');
    Route::put('attributes/{productAttributeId}', [ProductCatalogController::class, 'attributesUpdate'])
        ->middleware('permission:product-catalog.attribute.update');
    Route::delete('attributes/{productAttributeId}', [ProductCatalogController::class, 'attributesDestroy'])
        ->middleware('permission:product-catalog.attribute.delete');
    Route::post('attributes/{productAttributeId}/restore', [ProductCatalogController::class, 'attributesRestore'])
        ->middleware('permission:product-catalog.attribute.update');
    Route::delete('attributes/{productAttributeId}/force', [ProductCatalogController::class, 'attributesForceDestroy'])
        ->middleware('permission:product-catalog.attribute.delete');
    Route::delete('attributes/{productAttributeId}/values/{productAttributeValueId}', [ProductCatalogController::class, 'attributeValuesDestroy'])
        ->middleware('permission:product-catalog.attribute.delete');

    Route::get('templates/{productTemplateId}/attribute-matrix', [ProductCatalogController::class, 'templateMatrixShow'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/attribute-matrix', [ProductCatalogController::class, 'templateMatrixUpdate'])
        ->middleware('permission:product-catalog.template.update');
    Route::post('templates/{productTemplateId}/generate-variants', [ProductCatalogGenerateController::class, 'generate'])
        ->middleware('permission:product-catalog.variant.create');
    Route::get('templates/{productTemplateId}/combo-exclusions', [ProductCatalogController::class, 'comboExclusionsIndex'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/combo-exclusions', [ProductCatalogController::class, 'comboExclusionsSync'])
        ->middleware('permission:product-catalog.template.update');
    Route::get('templates/{productTemplateId}/categories', [ProductCatalogController::class, 'templateCategoriesIndex'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/categories', [ProductCatalogController::class, 'templateCategoriesSync'])
        ->middleware('permission:product-catalog.template.update');
    Route::get('templates/{productTemplateId}/bundle-components', [ProductBundleController::class, 'index'])
        ->middleware('permission:product-catalog.template.view');
    Route::put('templates/{productTemplateId}/bundle-components', [ProductBundleController::class, 'sync'])
        ->middleware('permission:product-catalog.template.update');
    Route::get('templates/{productTemplateId}/bundle-expand', [ProductBundleController::class, 'expand'])
        ->middleware('permission:product-catalog.template.view');

    Route::get('variants/{productVariantId}/images', [ProductVariantImageController::class, 'index'])
        ->middleware('permission:product-catalog.variant.view');
    Route::post('variants/{productVariantId}/images', [ProductVariantImageController::class, 'store'])
        ->middleware('permission:product-catalog.variant.update');
    Route::post('variant-images/{productVariantImageId}/primary', [ProductVariantImageController::class, 'setPrimary'])
        ->middleware('permission:product-catalog.variant.update');
    Route::delete('variant-images/{productVariantImageId}', [ProductVariantImageController::class, 'destroy'])
        ->middleware('permission:product-catalog.variant.update');

});
