<?php

use App\Modules\Inventory\Controllers\InventoryController;
use Illuminate\Support\Facades\Route;

/*
| Inventory W0 — /api/v1/inventory/...
| Permissions: inventory.warehouse.*, inventory.location.*, inventory.stock.view, inventory.movement.*
*/

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {

    Route::get('warehouses', [InventoryController::class, 'warehousesIndex'])
        ->middleware('permission:inventory.warehouse.view');
    Route::post('warehouses', [InventoryController::class, 'warehousesStore'])
        ->middleware('permission:inventory.warehouse.create');
    Route::put('warehouses/{warehouseId}', [InventoryController::class, 'warehousesUpdate'])
        ->middleware('permission:inventory.warehouse.update');
    Route::delete('warehouses/{warehouseId}', [InventoryController::class, 'warehousesDestroy'])
        ->middleware('permission:inventory.warehouse.delete');

    Route::get('locations', [InventoryController::class, 'locationsIndex'])
        ->middleware('permission:inventory.location.view');
    Route::post('warehouses/{warehouseId}/locations', [InventoryController::class, 'locationsStore'])
        ->middleware('permission:inventory.location.create');

    Route::get('stock-balances', [InventoryController::class, 'stockIndex'])
        ->middleware('permission:inventory.stock.view');

    Route::post('movements', [InventoryController::class, 'movementsStore'])
        ->middleware('permission:inventory.movement.create');
});
