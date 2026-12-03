<?php

use App\Modules\Marketing\Controllers\MarketingController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {
    Route::post('lead-sources', [MarketingController::class, 'storeSource'])
        ->middleware('permission:marketing.stage.manage');
    Route::post('pipeline-stages', [MarketingController::class, 'storeStage'])
        ->middleware('permission:marketing.stage.manage');
    Route::get('leads', [MarketingController::class, 'indexLeads'])
        ->middleware('permission:marketing.lead.view');
    Route::post('leads', [MarketingController::class, 'storeLead'])
        ->middleware('permission:marketing.lead.create');
    Route::post('leads/{id}/move-stage', [MarketingController::class, 'moveStage'])
        ->middleware('permission:marketing.lead.update');
    Route::post('leads/{id}/activities', [MarketingController::class, 'addActivity'])
        ->middleware('permission:marketing.activity.manage');
    Route::post('leads/{id}/qualify', [MarketingController::class, 'qualify'])
        ->middleware('permission:marketing.lead.convert');
});
