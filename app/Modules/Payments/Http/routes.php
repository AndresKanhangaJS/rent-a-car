<?php

use App\Modules\Payments\Http\Controllers\PaymentController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('payments')->name('payments.')
    ->group(function () {
        Route::get('/', [PaymentController::class, 'index'])->name('index');
        Route::get('debts', [PaymentController::class, 'debts'])->name('debts');
        Route::get('accounts/{account}', [PaymentController::class, 'show'])->whereNumber('account')->name('accounts.show');
        Route::post('accounts/{account}/entries', [PaymentController::class, 'store'])->whereNumber('account')->middleware('throttle:payments-write')->name('accounts.entries.store');
        Route::get('reservations/{reservation}', [PaymentController::class, 'reservation'])->whereNumber('reservation')->name('reservations.show');
        Route::post('reservations/{reservation}', [PaymentController::class, 'storeReservation'])->whereNumber('reservation')->middleware('throttle:payments-write')->name('reservations.store');
        Route::get('entries/{entry}/print', [PaymentController::class, 'print'])->whereNumber('entry')->name('entries.print');
        Route::post('entries/{entry}/void', [PaymentController::class, 'void'])->whereNumber('entry')->middleware('throttle:payments-write')->name('entries.void');
    });
