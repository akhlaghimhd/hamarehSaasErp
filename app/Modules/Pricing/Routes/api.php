<?php

use App\Modules\Pricing\Controllers\PricingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {
    Route::get('price-lists', [PricingController::class, 'index'])
        ->middleware('permission:pricing.list.view');
    Route::post('price-lists', [PricingController::class, 'store'])
        ->middleware('permission:pricing.list.manage');
    Route::put('price-lists/{priceListId}', [PricingController::class, 'update'])
        ->middleware('permission:pricing.list.manage');
    Route::delete('price-lists/{priceListId}', [PricingController::class, 'destroy'])
        ->middleware('permission:pricing.list.manage');
    Route::post('price-lists/{priceListId}/restore', [PricingController::class, 'restore'])
        ->middleware('permission:pricing.list.manage');
    Route::get('price-lists/{priceListId}/items', [PricingController::class, 'items'])
        ->middleware('permission:pricing.list.view');
    Route::post('price-lists/{priceListId}/items', [PricingController::class, 'addItem'])
        ->middleware('permission:pricing.list.manage');
    Route::post('resolve', [PricingController::class, 'resolve'])
        ->middleware('permission:pricing.list.view');
});
