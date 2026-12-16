<?php

use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Fleet\Application\Actions\DispatchTransfer;
use App\Modules\Fleet\Application\Actions\RequestTransfer;
use App\Modules\Fleet\Application\Actions\UpdateVehicle;
use App\Modules\Fleet\Domain\Enums\FuelLevel;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Reservations\Application\Actions\AssignVehicle;
use App\Modules\Reservations\Application\Actions\ConfirmReservation;
use App\Modules\Reservations\Application\Actions\MarkReservationConverted;
use App\Modules\Reservations\Application\Actions\ReservationAvailability;
use App\Modules\Reservations\Application\Actions\ReservationForRental;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Validation\ValidationException;

// Regressões das revisões de segurança e de BD da Fase 4 (spec R22 a R24).

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

test('data from another branch cannot be used in a reservation', function () {
    $ctx = reservationSetup(1);
    $other = reservationSetup(1);
    $counter = userWithRole(Role::CounterAgent, [$ctx['branch']]);
    $foreignDriver = Driver::factory()->create(['customer_id' => $other['customer']->id]);
    $foreignExtra = Extra::query()->create(['branch_id' => $other['branch']->id, 'code' => 'GPS', 'name' => 'GPS', 'charge_unit' => 'rental', 'amount' => kz(1000)]);
    $store = fn (array $overrides) => $this->actingAs($counter)->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(48), $overrides));

    $store(['customer_id' => $other['customer']->id])->assertSessionHasErrors('customer_id');
    $store(['driver_id' => $foreignDriver->id])->assertSessionHasErrors('driver_id');
    $store(['vehicle_id' => $other['vehicles'][0]->id])->assertSessionHasErrors('vehicle_id');
    $store(['extras' => [$foreignExtra->id => 1]])->assertSessionHasErrors();
    $this->actingAs($counter)->postJson(route('reservations.check'), reservationPayload($ctx, inHours(24), inHours(48), ['customer_id' => $other['customer']->id]))
        ->assertJsonPath('errors.customer_id', 'O cliente tem de pertencer à delegação de levantamento.');
    expect(Reservation::query()->withoutGlobalScopes()->count())->toBe(0);

    $mine = reserve($ctx, inHours(24), inHours(48));
    $theirs = reserve($other, inHours(24), inHours(48));
    $this->actingAs($counter)->put(route('reservations.vehicle', $mine), ['vehicle_id' => $other['vehicles'][0]->id])->assertSessionHasErrors('vehicle_id');
    $this->actingAs($counter)->postJson(route('reservations.check'), [...reservationPayload($ctx, inHours(24), inHours(48)), 'reservation_id' => $theirs->id])
        ->assertForbidden(); // igual para inexistente e de outra delegação
    $this->actingAs($counter)->getJson(route('reservations.customer', $other['customer']))->assertNotFound();
});

test('managers only configure their own branch and never the discount limits', function () {
    $mine = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$mine]);

    $this->actingAs($manager)->put(route('reservations.settings.update'), [
        'branch_id' => Branch::factory()->create()->id, 'buffer_minutes' => 90, 'pending_hold_minutes' => 720, 'min_advance_minutes' => 0,
        'max_advance_days' => 180, 'no_show_after_minutes' => 60, 'free_cancellation_hours' => 48, 'cancellation_fee_type' => 'none',
        'no_show_fee_type' => 'none', 'fee_currency' => 'AOA',
    ])->assertForbidden();
    $this->actingAs($manager)->put(route('reservations.discount-limits.update'), ['limits' => ['branch-manager' => '100']])->assertForbidden();
});

test('confirming a reservation does not re-check a discount given by someone else', function () {
    $ctx = reservationSetup(1);
    $pending = reserve($ctx, inHours(24), inHours(48), confirm: false, overrides: ['manual_discount_bp' => 1000, 'discount_reason' => 'Acordo pontual'], by: admin());

    $this->actingAs(userWithRole(Role::CounterAgent, [$ctx['branch']]))->post(route('reservations.confirm', $pending))->assertSessionHasNoErrors();
    expect($pending->fresh()->status)->toBe(ReservationStatus::Confirmed)->and($pending->fresh()->manual_discount_bp)->toBe(1000);
});

test('the reservations agent role requires mfa and writes are rate limited', function () {
    expect(Role::ReservationsAgent->requiresMfa())->toBeTrue()
        ->and(RateLimiter::limiter('reservations-write'))->not->toBeNull();
});

test('impossible dates in filters are ignored instead of failing', function () {
    $counter = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($counter)->get(route('reservations.index', ['from' => '2026-13-45', 'to' => '2026-02-30']))->assertOk();
    $this->actingAs($counter)->get(route('reservations.availability', ['from' => '2026-02-30']))->assertOk();
});

test('the confirmation uses the current category even with a stale model', function () {
    $ctx = reservationSetup(1);
    $otherCategory = VehicleCategory::factory()->create();
    $pending = reserve($ctx, inHours(24), inHours(48), confirm: false);

    // Outra gravação mudou a categoria (sem viaturas) depois de a rota carregar a reserva.
    $stale = Reservation::query()->findOrFail($pending->id);
    Reservation::query()->whereKey($pending->id)->update(['category_id' => $otherCategory->id]);

    expect(fn () => app(ConfirmReservation::class)->handle($stale, admin()))
        ->toThrow(ValidationException::class, 'Não há viaturas disponíveis desta categoria');
});

test('vehicles in transfer cannot be assigned and dispatch re-checks reservations', function () {
    $ctx = reservationSetup(2);
    [$v1, $v2] = $ctx['vehicles'];
    $r = reserve($ctx, inHours(24), inHours(48));
    $transfer = app(RequestTransfer::class)->handle($v1, Branch::factory()->create(), null, null, admin());

    expect(fn () => app(AssignVehicle::class)->handle($r, $v1->id))->toThrow(ValidationException::class, 'não está livre');

    // Atribuição gravada antes do pedido (corrida): a expedição recusa.
    Reservation::query()->whereKey($r->id)->update(['vehicle_id' => $v1->id]);
    expect(fn () => app(DispatchTransfer::class)->handle($transfer, $v1->odometer_km + 10, FuelLevel::Half, null, admin()))
        ->toThrow(ValidationException::class, 'reserva activa');

    expect(app(AssignVehicle::class)->handle($r, $v2->id)->vehicle_id)->toBe($v2->id);
});

test('an assigned vehicle keeps its category and finished reservations stop blocking transfers', function () {
    $ctx = reservationSetup(1);
    $vehicle = $ctx['vehicles'][0];
    $r = reserve($ctx, inHours(24), inHours(48), overrides: ['vehicle_id' => $vehicle->id]);

    expect(fn () => app(UpdateVehicle::class)->handle($vehicle, ['category_id' => VehicleCategory::factory()->create()->id]))
        ->toThrow(ValidationException::class, 'reservas activas');
    expect(app(UpdateVehicle::class)->handle($vehicle, ['notes' => 'Revista'])->category_id)->toBe($ctx['category']->id);

    // Confirmada que já terminou (nunca convertida): deixa de impedir a transferência.
    $this->travel(5)->days();
    expect(app(ReservationAvailability::class)->vehicleHasActiveReservations($vehicle->id))->toBeFalse()
        ->and($r->fresh()->status)->toBe(ReservationStatus::Confirmed);
});

test('dates from Luanda are converted to UTC when looking for overlaps', function () {
    $midnight = CarbonImmutable::parse('2027-01-11 00:00', 'Africa/Luanda');

    $bindings = array_map(fn ($d) => CarbonImmutable::instance($d)->format('Y-m-d H:i e'), Reservation::query()->overlapping($midnight, $midnight->addDay())->getBindings());

    expect($bindings)->toBe(['2027-01-11 23:00 UTC', '2027-01-10 23:00 UTC']);
});

test('public actions for rentals only see the given branch', function () {
    $ctx = reservationSetup(1);
    $r = reserve($ctx, inHours(24), inHours(48));
    $otherBranch = Branch::factory()->create()->id;

    expect(app(ReservationForRental::class)->handle($r->id, $otherBranch))->toBeNull()
        ->and(app(ReservationForRental::class)->handle($r->id, $ctx['branch']->id))->not->toBeNull();
    expect(fn () => app(MarkReservationConverted::class)->handle($r->id, $otherBranch))->toThrow(ModelNotFoundException::class);
});

test('the database rejects incoherent reservation states', function () {
    $ctx = reservationSetup(1);
    $r = reserve($ctx, inHours(24), inHours(48));
    $row = fn () => DB::table('reservations')->where('id', $r->id);

    foreach ([
        ['status' => 'cancelled'],                                  // sem data de cancelamento
        ['penalty_amount' => 100],                                  // penalização sem moeda e sem cancelamento
        ['expired' => true],                                        // expirada mas não cancelada
        ['hold_expires_at' => now()],                               // confirmada com prazo de pendente
        ['status' => 'no_show', 'no_show_at' => now()],             // sem autor
    ] as $change) {
        expect(fn () => $row()->update($change))->toThrow(QueryException::class);
    }
});
