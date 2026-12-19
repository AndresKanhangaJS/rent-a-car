<?php

use App\Modules\Rentals\Http\Controllers\RentalActionController;
use App\Modules\Rentals\Http\Controllers\RentalController;
use App\Modules\Rentals\Http\Controllers\RentalSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('rentals')->name('rentals.')
    ->group(function () {
        Route::get('/', [RentalController::class, 'index'])->name('index');
        Route::get('create', [RentalController::class, 'create'])->name('create');
        Route::post('/', [RentalController::class, 'store'])->middleware('throttle:rentals-write')->name('store');
        Route::post('reservations/{reservation}', [RentalController::class, 'fromReservation'])->whereNumber('reservation')->middleware('throttle:rentals-write')->name('from-reservation');
        Route::get('settings', [RentalSettingsController::class, 'edit'])->name('settings.edit');
        Route::put('settings', [RentalSettingsController::class, 'update'])->middleware('throttle:rentals-write')->name('settings.update');
        Route::put('catalog', [RentalSettingsController::class, 'catalog'])->middleware('throttle:rentals-write')->name('catalog.update');

        Route::get('{contract}', [RentalController::class, 'show'])->whereNumber('contract')->name('show');
        Route::get('{contract}/print', [RentalController::class, 'print'])->whereNumber('contract')->name('print');
        Route::get('{contract}/check-out', [RentalController::class, 'checkOut'])->whereNumber('contract')->name('check-out');
        Route::post('{contract}/check-out', [RentalActionController::class, 'checkOut'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('check-out.store');
        Route::get('{contract}/check-in', [RentalController::class, 'checkIn'])->whereNumber('contract')->name('check-in');
        Route::post('{contract}/check-in', [RentalActionController::class, 'checkIn'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('check-in.store');
        Route::post('{contract}/check-in/preview', [RentalActionController::class, 'preview'])->whereNumber('contract')->middleware('throttle:120,1')->name('check-in.preview');
        Route::post('{contract}/extend', [RentalActionController::class, 'extend'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('extend');
        Route::post('{contract}/swap', [RentalActionController::class, 'swap'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('swap');
        Route::post('{contract}/close', [RentalActionController::class, 'close'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('close');
        Route::post('{contract}/cancel', [RentalActionController::class, 'cancel'])->whereNumber('contract')->middleware('throttle:rentals-write')->name('cancel');
    });
