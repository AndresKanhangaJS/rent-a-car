<?php

use App\Modules\Fleet\Http\Controllers\CategoryController;
use App\Modules\Fleet\Http\Controllers\MakeController;
use App\Modules\Fleet\Http\Controllers\StatusController;
use App\Modules\Fleet\Http\Controllers\TransferController;
use App\Modules\Fleet\Http\Controllers\VehicleController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('fleet')->name('fleet.')
    ->group(function () {
        Route::resource('vehicles', VehicleController::class)->except(['destroy']);
        Route::patch('vehicles/{vehicle}/status', [VehicleController::class, 'updateStatus'])->name('vehicles.status');
        Route::post('vehicles/{vehicle}/odometer', [VehicleController::class, 'recordOdometer'])->name('vehicles.odometer');

        Route::get('transfers', [TransferController::class, 'index'])->name('transfers.index');
        Route::post('transfers', [TransferController::class, 'store'])->name('transfers.store');
        Route::patch('transfers/{transfer}/dispatch', [TransferController::class, 'dispatch'])->name('transfers.dispatch');
        Route::patch('transfers/{transfer}/receive', [TransferController::class, 'receive'])->name('transfers.receive');
        Route::patch('transfers/{transfer}/cancel', [TransferController::class, 'cancel'])->name('transfers.cancel');

        Route::resource('categories', CategoryController::class)->only(['index', 'store', 'update']);

        Route::resource('makes', MakeController::class)->only(['index', 'store', 'update']);
        Route::post('makes/{make}/models', [MakeController::class, 'storeModel'])->name('models.store');
        Route::put('models/{model}', [MakeController::class, 'updateModel'])->name('models.update');

        Route::resource('statuses', StatusController::class)->only(['index', 'store', 'update']);
    });
