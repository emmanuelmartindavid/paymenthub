<?php

use App\Http\Controllers\OperationsController;
use Illuminate\Support\Facades\Route;

Route::get('/', [OperationsController::class, 'index'])->name('operations.index');
Route::post('/login', [OperationsController::class, 'login'])->middleware('throttle:5,1')->name('operations.login');
Route::post('/logout', [OperationsController::class, 'logout'])->name('operations.logout');
