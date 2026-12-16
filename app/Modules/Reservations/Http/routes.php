<?php

use App\Modules\Reservations\Http\Controllers\AvailabilityController;
use App\Modules\Reservations\Http\Controllers\ReservationActionController;
use App\Modules\Reservations\Http\Controllers\ReservationController;
use App\Modules\Reservations\Http\Controllers\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('reservations')->name('reservations.')
    ->group(function () {
        Route::get('/', [ReservationController::class, 'index'])->name('index');
        Route::get('create', [ReservationController::class, 'create'])->name('create');
        Route::post('/', [ReservationController::class, 'store'])->middleware('throttle:reservations-write')->name('store');
        Route::post('check', [ReservationController::class, 'check'])->middleware('throttle:120,1')->name('check');
        Route::get('customers/{customer}', [ReservationController::class, 'customer'])->whereNumber('customer')->middleware('throttle:60,1')->name('customer');
        Route::get('availability', [AvailabilityController::class, 'index'])->name('availability');
        Route::get('settings', [SettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');
        Route::put('discount-limits', [SettingsController::class, 'limits'])->name('discount-limits.update');

        Route::get('{reservation}', [ReservationController::class, 'show'])->whereNumber('reservation')->name('show');
        Route::get('{reservation}/edit', [ReservationController::class, 'edit'])->whereNumber('reservation')->name('edit');
        Route::put('{reservation}', [ReservationController::class, 'update'])->whereNumber('reservation')->middleware('throttle:reservations-write')->name('update');
        Route::post('{reservation}/confirm', [ReservationActionController::class, 'confirm'])->whereNumber('reservation')->middleware('throttle:reservations-write')->name('confirm');
        Route::put('{reservation}/vehicle', [ReservationActionController::class, 'vehicle'])->whereNumber('reservation')->middleware('throttle:reservations-write')->name('vehicle');
        Route::post('{reservation}/cancel', [ReservationActionController::class, 'cancel'])->whereNumber('reservation')->middleware('throttle:reservations-write')->name('cancel');
        Route::post('{reservation}/no-show', [ReservationActionController::class, 'noShow'])->whereNumber('reservation')->middleware('throttle:reservations-write')->name('no-show');
    });
