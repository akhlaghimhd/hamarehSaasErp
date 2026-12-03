<?php

use App\Modules\Manufacturing\Controllers\ManufacturingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {
    Route::post('boms', [ManufacturingController::class, 'storeBom'])
        ->middleware('permission:mfg.bom.create');
    Route::post('work-centers', [ManufacturingController::class, 'storeWorkCenter'])
        ->middleware('permission:mfg.work-center.create');
    Route::post('production-orders', [ManufacturingController::class, 'storeProductionOrder'])
        ->middleware('permission:mfg.production.create');
    Route::post('production-orders/{id}/release', [ManufacturingController::class, 'releaseProductionOrder'])
        ->middleware('permission:mfg.production.release');
    Route::post('production-orders/{id}/complete', [ManufacturingController::class, 'completeProductionOrder'])
        ->middleware('permission:mfg.production.release');
});
