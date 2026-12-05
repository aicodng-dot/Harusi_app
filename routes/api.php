<?php

use App\Http\Controllers\Api\CustomerAppController;
use App\Http\Controllers\Api\DeviceAuthController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1/auth')->name('api.v1.auth.')->group(function (): void {
    Route::post('login', [DeviceAuthController::class, 'login'])->middleware('throttle:device-login')->name('login');
    Route::get('me', [DeviceAuthController::class, 'me'])->middleware('device.token:auth:read')->name('me');
    Route::post('logout', [DeviceAuthController::class, 'logout'])->middleware('device.token:auth:logout')->name('logout');
});

// Workflow 01 for the native Android customer app (same accounts and rules as the website).
Route::prefix('v1/customer')->name('api.v1.customer.')->group(function (): void {
    Route::post('register', [CustomerAppController::class, 'register'])->middleware('throttle:5,1')->name('register');
    Route::post('login', [CustomerAppController::class, 'login'])->middleware('throttle:login')->name('login');
    Route::post('forgot-password', [CustomerAppController::class, 'forgotPassword'])->middleware('throttle:password-recovery')->name('password.email');
    Route::post('reset-password/status', [CustomerAppController::class, 'resetStatus'])->middleware('throttle:password-reset')->name('password.status');
    Route::post('reset-password', [CustomerAppController::class, 'resetPassword'])->middleware('throttle:password-reset')->name('password.update');
    Route::get('me', [CustomerAppController::class, 'me'])->middleware('customer.token:customer:read')->name('me');
    Route::post('design', [CustomerAppController::class, 'selectDesign'])->middleware(['customer.token:customer:write', 'throttle:20,1'])->name('design');
    Route::post('artwork', [CustomerAppController::class, 'uploadArtwork'])->middleware(['customer.token:customer:write', 'throttle:10,1'])->name('artwork');
    Route::post('logout', [CustomerAppController::class, 'logout'])->middleware('customer.token:customer:logout')->name('logout');
});
