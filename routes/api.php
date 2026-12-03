<?php

use App\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post('/webhooks/{provider}', WebhookController::class)
    ->middleware('throttle:60,1')
    ->whereIn('provider', ['atlas', 'nova']);
