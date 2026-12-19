<?php

use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Rentals\Application\Actions\CancelRental;
use App\Modules\Rentals\Application\RentalNumber;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use App\Modules\Reservations\Domain\Models\Reservation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

test('the database allows one open contract per reservation and one active contract per vehicle', function () {
    $ctx = rentalSetup(2);
    $contract = openFromReservation($ctx, reserve($ctx, inHours(1), inHours(48)));

    // Duplicado da mesma reserva, como se dois pedidos tivessem passado a verificação ao mesmo tempo.
    expect(fn () => $contract->replicate()->fill(['number' => 'DUP-1'])->save())->toThrow(QueryException::class, 'rental_contracts_open_reservation_uq');

    $this->travel(1)->hours();
    $active = checkOutContract($ctx, $contract, $ctx['vehicles'][0]);
    expect(fn () => $active->replicate()->fill(['number' => 'DUP-2', 'reservation_id' => null])->save())->toThrow(QueryException::class, 'rental_contracts_active_vehicle_uq');

    // Um contrato cancelado não impede outro da mesma reserva.
    $walkIn = openWalkIn($ctx, $ctx['vehicles'][1], inHours(5));
    app(CancelRental::class)->handle($walkIn, 'Desistiu', $ctx['agent']);
    expect(openWalkIn($ctx, $ctx['vehicles'][1], inHours(5))->id)->not->toBe($walkIn->id);
});

test('check-out uses the current category of the reservation', function () {
    $ctx = rentalSetup(1);
    $reservation = reserve($ctx, inHours(1), inHours(48));
    $contract = openFromReservation($ctx, $reservation);

    // A reserva muda de categoria depois de o contrato ser aberto.
    $other = VehicleCategory::factory()->create();
    Reservation::query()->withoutGlobalScopes()->whereKey($reservation->id)->update(['category_id' => $other->id, 'model_id' => null, 'vehicle_id' => null]);
    $this->travel(1)->hours();

    expect(fn () => checkOutContract($ctx, $contract, $ctx['vehicles'][0]))->toThrow(ValidationException::class, 'indique o motivo');

    $active = checkOutContract($ctx, $contract, $ctx['vehicles'][0], ['upgrade_reason' => 'Categoria indisponível']);
    expect($active->reserved_category_id)->toBe($other->id)
        ->and($active->upgrade_reason)->toBe('Categoria indisponível');
});

test('closed or cancelled contracts cannot be changed or deleted at model level', function () {
    $ctx = rentalSetup(1);
    $cancelled = app(CancelRental::class)->handle(openWalkIn($ctx, $ctx['vehicles'][0], inHours(5)), 'Desistiu', $ctx['agent']);
    $model = RentalContract::query()->withoutGlobalScopes()->findOrFail($cancelled->id);

    expect(fn () => $model->fill(['notes' => 'alterado'])->save())->toThrow(LogicException::class)
        ->and(fn () => $model->delete())->toThrow(LogicException::class);
});

test('fuel rates only accept active categories', function () {
    $ctx = rentalSetup(1);
    $manager = userWithRole(Role::BranchManager, [$ctx['branch']]);

    $this->actingAs($manager)->put(route('rentals.settings.update'), [
        'branch_id' => $ctx['branch']->id, 'default_return_status_id' => '', 'fuel_currency' => 'AOA',
        'fuel_rates' => [999999 => '100,00'],
    ])->assertSessionHasErrors('fuel_rates');

    expect(BranchFuelRate::query()->withoutGlobalScopes()->count())->toBe(0);
});

test('contract numbers continue the sequence and restart each year', function () {
    $ctx = rentalSetup(1);
    $numbers = app(RentalNumber::class);
    $code = $ctx['branch']->code;

    expect([$numbers->next($ctx['branch']->id), $numbers->next($ctx['branch']->id)])->toBe(["{$code}-CT-2027-000001", "{$code}-CT-2027-000002"]);

    $this->travelTo(now('UTC')->setDate(2028, 1, 2));
    expect($numbers->next($ctx['branch']->id))->toBe("{$code}-CT-2028-000001");
});

test('the short lock wait only lasts for the locking transaction', function () {
    $ctx = rentalSetup(1);
    $global = (int) DB::selectOne('select @@global.innodb_lock_wait_timeout as v')->v;

    DB::transaction(function () use ($ctx) {
        app(RentalCapacity::class)->lock($ctx['branch']->id, [$ctx['category']->id]);
        expect((int) DB::selectOne('select @@session.innodb_lock_wait_timeout as v')->v)->toBe(10);
    });
    expect((int) DB::selectOne('select @@session.innodb_lock_wait_timeout as v')->v)->toBe($global);

    try {
        DB::transaction(function () use ($ctx) {
            app(RentalCapacity::class)->lock($ctx['branch']->id, [$ctx['category']->id]);
            throw new RuntimeException('rollback');
        });
    } catch (RuntimeException) {
    }
    expect((int) DB::selectOne('select @@session.innodb_lock_wait_timeout as v')->v)->toBe($global);
});
