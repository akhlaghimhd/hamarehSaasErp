<?php

use App\Modules\ProductCatalog\Controllers\ProductCatalogController;
use Illuminate\Support\Facades\Route;

/*
| ProductCatalog W0 — registered as /api/v1/product-catalog/...
| Middleware stack (auth, tenant, scopes) applied by app route groups as for other modules.
*/

Route::middleware(['auth:sanctum'])->group(function () {
    Route::get('categories', [ProductCatalogController::class, 'categoriesIndex']);
    Route::post('categories', [ProductCatalogController::class, 'categoriesStore']);
    Route::put('categories/{productCategoryId}', [ProductCatalogController::class, 'categoriesUpdate']);
    Route::delete('categories/{productCategoryId}', [ProductCatalogController::class, 'categoriesDestroy']);

    Route::get('templates', [ProductCatalogController::class, 'templatesIndex']);
    Route::post('templates', [ProductCatalogController::class, 'templatesStore']);
    Route::get('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesShow']);
    Route::put('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesUpdate']);
    Route::delete('templates/{productTemplateId}', [ProductCatalogController::class, 'templatesDestroy']);

    Route::get('variants', [ProductCatalogController::class, 'variantsIndex']);
    Route::post('templates/{productTemplateId}/variants', [ProductCatalogController::class, 'variantsStore']);
    Route::put('variants/{productVariantId}', [ProductCatalogController::class, 'variantsUpdate']);
    Route::delete('variants/{productVariantId}', [ProductCatalogController::class, 'variantsDestroy']);
});
