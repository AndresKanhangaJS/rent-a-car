<?php

use App\Modules\Audit\AuditServiceProvider;
use App\Modules\Billing\BillingServiceProvider;
use App\Modules\Customers\CustomersServiceProvider;
use App\Modules\Fleet\FleetServiceProvider;
use App\Modules\Identity\IdentityServiceProvider;
use App\Modules\Organization\OrganizationServiceProvider;
use App\Modules\Payments\PaymentsServiceProvider;
use App\Modules\Pricing\PricingServiceProvider;
use App\Modules\Rentals\RentalsServiceProvider;
use App\Modules\Reservations\ReservationsServiceProvider;
use App\Modules\Shared\SharedServiceProvider;
use App\Providers\AppServiceProvider;
use App\Providers\FortifyServiceProvider;
use App\Providers\HorizonServiceProvider;

return [
    AppServiceProvider::class,
    FortifyServiceProvider::class,
    HorizonServiceProvider::class,
    // Módulos (ADR 001)
    SharedServiceProvider::class,
    OrganizationServiceProvider::class,
    IdentityServiceProvider::class,
    AuditServiceProvider::class,
    FleetServiceProvider::class,
    CustomersServiceProvider::class,
    PricingServiceProvider::class,
    ReservationsServiceProvider::class,
    RentalsServiceProvider::class,
    PaymentsServiceProvider::class,
    BillingServiceProvider::class, // depois de Payments (ordem dos listeners)
];
