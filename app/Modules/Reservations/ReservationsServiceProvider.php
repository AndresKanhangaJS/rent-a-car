<?php

namespace App\Modules\Reservations;

use App\Modules\Reservations\Console\ExpireReservationsCommand;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Policies\ReservationPolicy;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class ReservationsServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Reservation::class, ReservationPolicy::class);

        // Gravações (e emails ao cliente) limitadas por utilizador (revisão de segurança).
        RateLimiter::for('reservations-write', fn (Request $request) => Limit::perMinute(30)->by((string) ($request->user()?->getAuthIdentifier() ?? $request->ip())));

        if ($this->app->runningInConsole()) {
            $this->commands([ExpireReservationsCommand::class]);
        }

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
