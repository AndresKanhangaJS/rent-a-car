<?php

use App\Modules\Customers\Http\Controllers\BlockController;
use App\Modules\Customers\Http\Controllers\BlockReasonController;
use App\Modules\Customers\Http\Controllers\CustomerController;
use App\Modules\Customers\Http\Controllers\DriverController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('customers')->name('customers.')
    ->group(function () {
        Route::get('lookup', [CustomerController::class, 'lookup'])->middleware('throttle:60,1')->name('lookup');

        Route::get('block-reasons', [BlockReasonController::class, 'index'])->name('block-reasons.index');
        Route::post('block-reasons', [BlockReasonController::class, 'store'])->name('block-reasons.store');
        Route::put('block-reasons/{blockReason}', [BlockReasonController::class, 'update'])->name('block-reasons.update');

        Route::get('/', [CustomerController::class, 'index'])->name('index');
        Route::get('create', [CustomerController::class, 'create'])->name('create');
        Route::post('/', [CustomerController::class, 'store'])->name('store');
        Route::get('{customer}', [CustomerController::class, 'show'])->whereNumber('customer')->name('show');
        Route::get('{customer}/edit', [CustomerController::class, 'edit'])->whereNumber('customer')->name('edit');
        Route::put('{customer}', [CustomerController::class, 'update'])->whereNumber('customer')->name('update');
        Route::put('{customer}/fiscal', [CustomerController::class, 'updateFiscal'])->whereNumber('customer')->name('fiscal');
        Route::patch('{customer}/status', [CustomerController::class, 'updateStatus'])->whereNumber('customer')->name('status');

        Route::post('{customer}/drivers', [DriverController::class, 'store'])->whereNumber('customer')->name('drivers.store');
        Route::put('{customer}/drivers/{driver}', [DriverController::class, 'update'])->whereNumber(['customer', 'driver'])->name('drivers.update');

        Route::patch('{customer}/block', [BlockController::class, 'block'])->whereNumber('customer')->name('block');
        Route::patch('{customer}/unblock', [BlockController::class, 'unblock'])->whereNumber('customer')->name('unblock');
    });
