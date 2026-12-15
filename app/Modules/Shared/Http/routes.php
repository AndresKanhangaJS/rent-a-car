<?php

use App\Modules\Shared\Http\Controllers\ImportController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])->group(function () {
    Route::get('imports', [ImportController::class, 'index'])->name('imports.index');
    Route::post('imports', [ImportController::class, 'store'])->middleware('throttle:10,1')->name('imports.store');
    Route::get('imports/templates/{type}', [ImportController::class, 'template'])->name('imports.template');
    Route::get('imports/{import}', [ImportController::class, 'show'])->name('imports.show');
    Route::get('imports/{import}/errors', [ImportController::class, 'errors'])->name('imports.errors');
});
