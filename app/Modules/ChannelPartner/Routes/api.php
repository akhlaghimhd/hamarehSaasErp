<?php

use App\Modules\ChannelPartner\Controllers\ChannelPartnerController;
use Illuminate\Support\Facades\Route;

Route::middleware(['auth:sanctum', 'tenant.context', 'load.scopes'])->group(function () {
    Route::post('partners', [ChannelPartnerController::class, 'storePartner'])
        ->middleware('permission:channel.partner.create');
    Route::post('agreements', [ChannelPartnerController::class, 'storeAgreement'])
        ->middleware('permission:channel.agreement.manage');
    Route::post('agreements/{agreementId}/commission-rules', [ChannelPartnerController::class, 'storeCommissionRule'])
        ->middleware('permission:channel.agreement.manage');
    Route::post('commissions/calculate', [ChannelPartnerController::class, 'calculateCommission'])
        ->middleware('permission:channel.commission.calculate');
});
