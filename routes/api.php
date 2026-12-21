<?php

use App\Http\Controllers\Api\CustomerAppController;
use App\Http\Controllers\Api\CustomerCardController;
use App\Http\Controllers\Api\CustomerEventsController;
use App\Http\Controllers\Api\CustomerGuestsController;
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

    // Workflow 02: My Events, Create Event, Event Dashboard and event management.
    Route::get('events', [CustomerEventsController::class, 'index'])->middleware('customer.token:customer:read')->name('events.index');
    Route::post('events', [CustomerEventsController::class, 'store'])->middleware(['customer.token:customer:write', 'throttle:20,1'])->name('events.store');
    Route::get('events/{event}', [CustomerEventsController::class, 'show'])->whereNumber('event')->middleware('customer.token:customer:read')->name('events.show');
    Route::put('events/{event}', [CustomerEventsController::class, 'update'])->whereNumber('event')->middleware(['customer.token:customer:write', 'throttle:30,1'])->name('events.update');
    Route::delete('events/{event}', [CustomerEventsController::class, 'destroy'])->whereNumber('event')->middleware(['customer.token:customer:write', 'throttle:10,1'])->name('events.destroy');

    // Workflow 04: Invitation Card workspace (templates, design, draft, save, photos, own artwork).
    Route::prefix('events/{event}/card')->whereNumber('event')->name('events.card.')->group(function (): void {
        Route::get('templates', [CustomerCardController::class, 'templates'])->middleware('customer.token:customer:read')->name('templates');
        Route::get('/', [CustomerCardController::class, 'show'])->middleware('customer.token:customer:read')->name('show');
        Route::put('draft', [CustomerCardController::class, 'draft'])->middleware(['customer.token:customer:write', 'throttle:120,1,card-draft'])->name('draft');
        Route::delete('draft', [CustomerCardController::class, 'discard'])->middleware(['customer.token:customer:write', 'throttle:30,1,card-discard'])->name('discard');
        Route::post('/', [CustomerCardController::class, 'save'])->middleware(['customer.token:customer:write', 'throttle:30,1,card-save'])->name('save');
        Route::post('photos', [CustomerCardController::class, 'photo'])->middleware(['customer.token:customer:write', 'throttle:30,1,card-photo'])->name('photo');
        Route::post('artwork', [CustomerCardController::class, 'artwork'])->middleware(['customer.token:customer:write', 'throttle:10,1,card-artwork'])->name('artwork');
        Route::get('photos/{photo}', [CustomerCardController::class, 'image'])->where('photo', '[a-f0-9]{32}')->middleware(['customer.token:customer:read', 'throttle:600,1,card-image'])->name('image');
    });

    // Workflow 03: Independent Guest Management (list, details, add, edit, remove, import).
    Route::prefix('events/{event}/guests')->whereNumber('event')->name('events.guests.')->group(function (): void {
        Route::get('/', [CustomerGuestsController::class, 'index'])->middleware('customer.token:customer:read')->name('index');
        Route::post('/', [CustomerGuestsController::class, 'store'])->middleware(['customer.token:customer:write', 'throttle:60,1'])->name('store');
        Route::get('import/sample', [CustomerGuestsController::class, 'sample'])->middleware('customer.token:customer:read')->name('import.sample');
        Route::post('import/preview', [CustomerGuestsController::class, 'preview'])->middleware(['customer.token:customer:write', 'throttle:20,1'])->name('import.preview');
        Route::post('import/confirm', [CustomerGuestsController::class, 'confirm'])->middleware(['customer.token:customer:write', 'throttle:20,1'])->name('import.confirm');
        Route::get('{guest}', [CustomerGuestsController::class, 'show'])->whereNumber('guest')->middleware('customer.token:customer:read')->name('show');
        Route::put('{guest}', [CustomerGuestsController::class, 'update'])->whereNumber('guest')->middleware(['customer.token:customer:write', 'throttle:60,1'])->name('update');
        Route::delete('{guest}', [CustomerGuestsController::class, 'destroy'])->whereNumber('guest')->middleware(['customer.token:customer:write', 'throttle:30,1'])->name('destroy');
    });
});
