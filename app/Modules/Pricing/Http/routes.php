<?php

use App\Modules\Pricing\Http\Controllers\AgreementController;
use App\Modules\Pricing\Http\Controllers\CurrencyController;
use App\Modules\Pricing\Http\Controllers\ExtraController;
use App\Modules\Pricing\Http\Controllers\QuoteController;
use App\Modules\Pricing\Http\Controllers\RatePlanController;
use App\Modules\Pricing\Http\Controllers\RatePlanItemController;
use App\Modules\Pricing\Http\Controllers\SeasonController;
use App\Modules\Pricing\Http\Controllers\SettingsController;
use App\Modules\Pricing\Http\Controllers\TaxRateController;
use Illuminate\Support\Facades\Route;

Route::middleware(['web', 'auth', 'verified', 'mfa'])
    ->prefix('pricing')->name('pricing.')
    ->group(function () {
        Route::get('rate-plans', [RatePlanController::class, 'index'])->name('rate-plans.index');
        Route::post('rate-plans', [RatePlanController::class, 'store'])->name('rate-plans.store');
        Route::get('rate-plans/{ratePlan}', [RatePlanController::class, 'show'])->whereNumber('ratePlan')->name('rate-plans.show');
        Route::put('rate-plans/{ratePlan}', [RatePlanController::class, 'update'])->whereNumber('ratePlan')->name('rate-plans.update');
        Route::post('rate-plans/{ratePlan}/copy', [RatePlanController::class, 'copy'])->whereNumber('ratePlan')->name('rate-plans.copy');
        Route::post('rate-plans/{ratePlan}/items', [RatePlanItemController::class, 'store'])->whereNumber('ratePlan')->name('rate-plans.items.store');
        Route::put('rate-plans/{ratePlan}/items/{item}', [RatePlanItemController::class, 'update'])->whereNumber(['ratePlan', 'item'])->name('rate-plans.items.update');
        Route::delete('rate-plans/{ratePlan}/items/{item}', [RatePlanItemController::class, 'destroy'])->whereNumber(['ratePlan', 'item'])->name('rate-plans.items.destroy');

        Route::get('seasons', [SeasonController::class, 'index'])->name('seasons.index');
        Route::post('seasons', [SeasonController::class, 'store'])->name('seasons.store');
        Route::put('seasons/{season}', [SeasonController::class, 'update'])->whereNumber('season')->name('seasons.update');

        Route::get('extras', [ExtraController::class, 'index'])->name('extras.index');
        Route::post('extras', [ExtraController::class, 'store'])->name('extras.store');
        Route::put('extras/{extra}', [ExtraController::class, 'update'])->whereNumber('extra')->name('extras.update');

        Route::get('agreements', [AgreementController::class, 'index'])->name('agreements.index');
        Route::get('agreements/companies', [AgreementController::class, 'companies'])->middleware('throttle:60,1')->name('agreements.companies');
        Route::post('agreements', [AgreementController::class, 'store'])->name('agreements.store');
        Route::put('agreements/{agreement}', [AgreementController::class, 'update'])->whereNumber('agreement')->name('agreements.update');

        Route::get('tax-rates', [TaxRateController::class, 'index'])->name('tax-rates.index');
        Route::post('tax-rates', [TaxRateController::class, 'store'])->name('tax-rates.store');
        Route::put('tax-rates/{taxRate}', [TaxRateController::class, 'update'])->whereNumber('taxRate')->name('tax-rates.update');

        Route::get('currencies', [CurrencyController::class, 'index'])->name('currencies.index');
        Route::post('currencies', [CurrencyController::class, 'store'])->name('currencies.store');
        Route::put('currencies/{currency}', [CurrencyController::class, 'update'])->where('currency', '[A-Z]{3}')->name('currencies.update');

        Route::put('settings', [SettingsController::class, 'update'])->name('settings.update');

        Route::get('quote', [QuoteController::class, 'show'])->name('quote.show');
        Route::post('quote', [QuoteController::class, 'store'])->middleware('throttle:120,1')->name('quote.store');
    });
