<?php

namespace App\Modules\Organization;

use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Organization\Policies\BranchPolicy;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class OrganizationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        // Um por pedido/job: cache de delegações acessíveis não atravessa pedidos.
        $this->app->scoped(BranchAccess::class);
    }

    public function boot(): void
    {
        Gate::policy(Branch::class, BranchPolicy::class);

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
