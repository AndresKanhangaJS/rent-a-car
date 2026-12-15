<?php

namespace App\Modules\Fleet;

use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Fleet\Imports\CatalogImporter;
use App\Modules\Fleet\Imports\CategoriesImporter;
use App\Modules\Fleet\Imports\VehiclesImporter;
use App\Modules\Fleet\Policies\VehiclePolicy;
use App\Modules\Fleet\Policies\VehicleTransferPolicy;
use App\Modules\Shared\Import\ImportRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class FleetServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        Gate::policy(Vehicle::class, VehiclePolicy::class);
        Gate::policy(VehicleTransfer::class, VehicleTransferPolicy::class);

        $imports = $this->app->make(ImportRegistry::class);
        $imports->register(VehiclesImporter::class);
        $imports->register(CategoriesImporter::class);
        $imports->register(CatalogImporter::class);

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
