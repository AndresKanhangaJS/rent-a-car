<?php

use App\Modules\Identity\Http\Controllers\ActiveBranchController;
use App\Modules\Identity\Http\Controllers\InvitationController;
use App\Modules\Identity\Http\Controllers\MfaEnrolmentController;
use App\Modules\Identity\Http\Controllers\RoleController;
use App\Modules\Identity\Http\Controllers\UserController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'guest'])->group(function () {
    Route::get('invitation/{token}', [InvitationController::class, 'show'])->name('invitation.show');
    Route::post('invitation', [InvitationController::class, 'store'])->middleware('throttle:6,1')->name('invitation.store');
});

Route::middleware(['web', 'auth'])->prefix('mfa/enrolment')->name('mfa-enrolment.')->group(function () {
    Route::get('/', [MfaEnrolmentController::class, 'show'])->name('show');
    Route::post('/', [MfaEnrolmentController::class, 'store'])->middleware('throttle:3,10')->name('store');
    Route::get('{user}', [MfaEnrolmentController::class, 'verify'])->middleware(['signed', 'throttle:6,1'])->name('verify');
});

Route::middleware(['web', 'auth', 'verified', 'mfa'])->group(function () {
    Route::put('active-branch', [ActiveBranchController::class, 'update'])->name('active-branch.update');

    Route::prefix('admin')->name('admin.')->group(function () {
        Route::resource('users', UserController::class)->except(['show', 'destroy']);
        Route::patch('users/{user}/status', [UserController::class, 'updateStatus'])->name('users.status');
        Route::post('users/{user}/invitation', [UserController::class, 'resendInvitation'])->name('users.invitation');
        Route::get('roles', [RoleController::class, 'index'])->name('roles.index');
    });
});
