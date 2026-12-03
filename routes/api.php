<?php

use App\Http\Controllers\PaymentController;
use App\Http\Controllers\WebhookController;
use App\Http\Middleware\AuthenticateMerchant;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/{provider}', WebhookController::class)
    ->middleware('throttle:60,1')
    ->whereIn('provider', ['atlas', 'nova']);

Route::middleware([AuthenticateMerchant::class, 'throttle:60,1'])->prefix('v1')->group(function () {
    Route::post('/payments', [PaymentController::class, 'store']);
    Route::get('/payments/{id}', [PaymentController::class, 'show'])->whereUuid('id');
});
