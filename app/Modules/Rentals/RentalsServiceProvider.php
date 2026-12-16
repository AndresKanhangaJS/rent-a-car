<?php

namespace App\Modules\Rentals;

use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Policies\RentalContractPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class RentalsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(RentalContract::class, RentalContractPolicy::class);

        RateLimiter::for('rentals-write', fn (Request $request) => Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        Route::bind('contract', fn (string $value) => RentalContract::query()->whereKey((int) $value)->firstOrFail());

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
