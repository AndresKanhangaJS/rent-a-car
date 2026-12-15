<?php

use App\Modules\Organization\Http\Controllers\BranchController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('admin')->name('admin.')
    ->group(function () {
        Route::resource('branches', BranchController::class)->except(['show', 'destroy']);
        Route::patch('branches/{branch}/status', [BranchController::class, 'updateStatus'])->name('branches.status');
    });
