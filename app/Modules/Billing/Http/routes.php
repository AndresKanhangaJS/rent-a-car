<?php

use App\Modules\Billing\Http\Controllers\BillingController;
use App\Modules\Billing\Http\Controllers\BillingSettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('billing')->name('billing.')
    ->group(function () {
        Route::get('/', [BillingController::class, 'index'])->name('index');
        Route::get('documents/{document}', [BillingController::class, 'show'])->whereNumber('document')->name('documents.show');
        Route::get('documents/{document}/print', [BillingController::class, 'print'])->whereNumber('document')->name('documents.print');
        Route::post('documents/{document}/credit-notes', [BillingController::class, 'creditNote'])->whereNumber('document')->middleware('throttle:billing-write')->name('documents.credit-notes.store');
        Route::post('documents/{document}/cancel', [BillingController::class, 'cancel'])->whereNumber('document')->middleware('throttle:billing-write')->name('documents.cancel');
        Route::get('pending', [BillingController::class, 'pending'])->name('pending');
        Route::post('pending/{pending}/issue', [BillingController::class, 'issuePending'])->whereNumber('pending')->middleware('throttle:billing-write')->name('pending.issue');

        Route::get('series', [BillingSettingsController::class, 'series'])->name('series.index');
        Route::post('series', [BillingSettingsController::class, 'storeSeries'])->middleware('throttle:billing-write')->name('series.store');
        Route::post('series/{series}/verify', [BillingSettingsController::class, 'verify'])->whereNumber('series')->middleware('throttle:billing-write')->name('series.verify');
        Route::get('settings', [BillingSettingsController::class, 'settings'])->name('settings');
        Route::put('settings/issuer', [BillingSettingsController::class, 'saveIssuer'])->middleware('throttle:billing-write')->name('settings.issuer');
        Route::post('settings/exemptions', [BillingSettingsController::class, 'storeExemption'])->middleware('throttle:billing-write')->name('settings.exemptions.store');
        Route::put('settings/exemptions/{exemption}', [BillingSettingsController::class, 'updateExemption'])->whereNumber('exemption')->middleware('throttle:billing-write')->name('settings.exemptions.update');
    });
