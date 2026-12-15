<?php

namespace App\Modules\Pricing;

use App\Modules\Pricing\Domain\Models\CorporateAgreement;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\Season;
use App\Modules\Pricing\Imports\RatePlanItemsImporter;
use App\Modules\Pricing\Policies\CorporateAgreementPolicy;
use App\Modules\Pricing\Policies\PricingPolicy;
use App\Modules\Shared\Import\ImportRegistry;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\ServiceProvider;

class PricingServiceProvider extends ServiceProvider
{
    public function boot(): void
    {
        foreach ([RatePlan::class, Season::class, Extra::class] as $model) {
            Gate::policy($model, PricingPolicy::class);
        }
        Gate::policy(CorporateAgreement::class, CorporateAgreementPolicy::class);

        $this->app->make(ImportRegistry::class)->register(RatePlanItemsImporter::class);

        Route::group([], __DIR__.'/Http/routes.php');
    }
}
