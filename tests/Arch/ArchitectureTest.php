<?php

// Regras de arquitectura (ADR 001). Acrescentar regras por módulo à medida que os módulos surgem.

arch('no debugging statements')
    ->expect(['dd', 'dump', 'ray', 'var_dump', 'print_r'])
    ->not->toBeUsed();

arch('controllers do not use the DB facade directly')
    ->expect('App\Http\Controllers')
    ->not->toUse('Illuminate\Support\Facades\DB');

arch('application code uses strict security presets')
    ->preset()->security()->ignoring('assert');

arch('domain layer does not depend on the HTTP layer')
    ->expect(['App\Modules\Organization\Domain', 'App\Modules\Identity\Domain', 'App\Modules\Audit\Domain'])
    ->not->toUse(['Illuminate\Http', 'Inertia']);

arch('actions expose a handle method')
    ->expect(['App\Modules\Organization\Application\Actions', 'App\Modules\Identity\Application\Actions'])
    ->toHaveMethod('handle')
    ->ignoring('App\Modules\Identity\Application\Actions\GuardAdministrators');

arch('fleet and customers domain layers do not depend on HTTP')
    ->expect(['App\Modules\Fleet\Domain', 'App\Modules\Customers\Domain'])
    ->not->toUse(['Illuminate\Http', 'Inertia']);

arch('fleet and customers actions expose a handle method')
    ->expect(['App\Modules\Fleet\Application\Actions', 'App\Modules\Customers\Application\Actions'])
    ->toHaveMethod('handle');

arch('customers module does not depend on fleet internals')
    ->expect('App\Modules\Customers')
    ->not->toUse('App\Modules\Fleet');

arch('pricing domain does not depend on HTTP')
    ->expect('App\\Modules\\Pricing\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Inertia']);

arch('pricing actions expose a handle method')
    ->expect('App\\Modules\\Pricing\\Application\\Actions')
    ->toHaveMethod('handle');

arch('pricing uses fleet and customers only through their public actions')
    ->expect('App\\Modules\\Pricing')
    ->not->toUse(['App\\Modules\\Fleet\\Domain', 'App\\Modules\\Customers\\Domain']);

arch('reservations domain does not depend on HTTP')
    ->expect('App\\Modules\\Reservations\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Inertia']);

arch('reservations actions expose a handle method')
    ->expect('App\\Modules\\Reservations\\Application\\Actions')
    ->toHaveMethod('handle');

arch('reservations uses other modules only through their public actions')
    ->expect('App\\Modules\\Reservations')
    ->not->toUse(['App\\Modules\\Fleet\\Domain', 'App\\Modules\\Customers\\Domain', 'App\\Modules\\Pricing\\Domain']);

arch('rentals domain does not depend on HTTP')
    ->expect('App\\Modules\\Rentals\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Inertia']);

arch('rentals actions expose a handle method')
    ->expect('App\\Modules\\Rentals\\Application\\Actions')
    ->toHaveMethod('handle');

arch('rentals uses other modules only through their public actions')
    ->expect('App\\Modules\\Rentals')
    ->not->toUse(['App\\Modules\\Fleet\\Domain', 'App\\Modules\\Customers\\Domain', 'App\\Modules\\Pricing\\Domain', 'App\\Modules\\Reservations\\Domain']);

arch('reservations does not depend on rentals internals')
    ->expect('App\\Modules\\Reservations')
    ->not->toUse('App\\Modules\\Rentals\\Domain');

arch('payments domain does not depend on HTTP')
    ->expect('App\\Modules\\Payments\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Inertia']);

arch('payments actions expose a handle method')
    ->expect('App\\Modules\\Payments\\Application\\Actions')
    ->toHaveMethod('handle');

arch('payments uses other modules only through their public actions and events')
    ->expect('App\\Modules\\Payments')
    ->not->toUse([
        'App\\Modules\\Fleet\\Domain', 'App\\Modules\\Customers\\Domain', 'App\\Modules\\Pricing\\Domain',
        'App\\Modules\\Reservations\\Domain', 'App\\Modules\\Rentals\\Domain',
    ]);

arch('other modules do not depend on payments internals')
    ->expect(['App\\Modules\\Rentals', 'App\\Modules\\Reservations', 'App\\Modules\\Customers'])
    ->not->toUse('App\\Modules\\Payments\\Domain');

arch('billing domain does not depend on HTTP')
    ->expect('App\\Modules\\Billing\\Domain')
    ->not->toUse(['Illuminate\\Http', 'Inertia']);

arch('billing actions expose a handle method')
    ->expect('App\\Modules\\Billing\\Application\\Actions')
    ->toHaveMethod('handle');

arch('billing uses other modules only through their public actions and events')
    ->expect('App\\Modules\\Billing')
    ->not->toUse([
        'App\\Modules\\Fleet\\Domain', 'App\\Modules\\Customers\\Domain', 'App\\Modules\\Pricing\\Domain',
        'App\\Modules\\Reservations\\Domain', 'App\\Modules\\Rentals\\Domain', 'App\\Modules\\Payments\\Domain',
    ]);

arch('other modules do not depend on billing')
    ->expect(['App\\Modules\\Rentals', 'App\\Modules\\Reservations', 'App\\Modules\\Customers', 'App\\Modules\\Payments', 'App\\Modules\\Pricing'])
    ->not->toUse('App\\Modules\\Billing');
