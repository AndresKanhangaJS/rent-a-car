<?php

namespace App\Modules\Customers;

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Imports\CustomersImporter;
use App\Modules\Customers\Policies\CustomerPolicy;
use App\Modules\Shared\Import\ImportRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class CustomersServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Customer::class, CustomerPolicy::class);

        $this->app->make(ImportRegistry::class)->register(CustomersImporter::class);

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
