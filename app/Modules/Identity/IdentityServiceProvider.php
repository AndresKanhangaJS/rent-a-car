<?php

namespace App\Modules\Identity;

use App\Models\User;
use App\Modules\Identity\Console\CreateAdministratorCommand;
use App\Modules\Identity\Http\Middleware\RequireMfa;
use App\Modules\Identity\Http\Responses\NeutralPasswordResetLinkResponse;
use App\Modules\Identity\Policies\UserPolicy;
use Illuminate\Auth\Events\Login;
use Illuminate\Routing\Router;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;
use Laravel\Fortify\Contracts\FailedPasswordResetLinkRequestResponse;
use Laravel\Passkeys\Passkeys;

class IdentityServiceProvider extends ServiceProvider
{
    public function boot(Router $router): void
    {
        Gate::policy(User::class, UserPolicy::class);

        $router->aliasMiddleware('mfa', RequireMfa::class);

        // O login por passkey não passa por Fortify::authenticateUsing (RN-11: contas inactivas não entram).
        Passkeys::authorizeLoginUsing(fn ($request, $user) => $user instanceof User && $user->is_active);

        $this->app->bind(FailedPasswordResetLinkRequestResponse::class, NeutralPasswordResetLinkResponse::class);

        Event::listen(function (Login $event) {
            if ($event->user instanceof User) {
                $event->user->forceFill(['last_login_at' => now()])->saveQuietly();
            }
        });

        if ($this->app->runningInConsole()) {
            $this->commands([CreateAdministratorCommand::class]);
        }

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
