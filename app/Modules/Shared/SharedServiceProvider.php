<?php

namespace App\Modules\Shared;

use App\Modules\Shared\Console\PruneImportFilesCommand;
use App\Modules\Shared\Import\ImportRegistry;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class SharedServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ImportRegistry::class);
    }

    public function boot(): void
    {
        if ($this->app->runningInConsole()) {
            $this->commands([PruneImportFilesCommand::class]);
        }

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
