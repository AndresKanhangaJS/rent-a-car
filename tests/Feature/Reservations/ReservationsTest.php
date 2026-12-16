<?php

use App\Modules\Fleet\Application\Actions\RequestTransfer;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Pricing\Domain\Models\Extra;
use App\Modules\Pricing\Domain\Models\RatePlanBand;
use App\Modules\Reservations\Application\Actions\AssignVehicle;
use App\Modules\Reservations\Application\Actions\CancelReservation;
use App\Modules\Reservations\Application\Actions\ConfirmReservation;
use App\Modules\Reservations\Application\Actions\MarkNoShow;
use App\Modules\Reservations\Application\Actions\SaveReservation;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use App\Modules\Reservations\Notifications\ReservationRecipient;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Validation\ValidationException;

beforeEach(function () {
    $this->travelTo(now('UTC')->setDate(2027, 1, 10)->setTime(8, 0));
    Notification::fake();
});

// T-02 / CA-01
test('a category cannot be booked beyond its available fleet', function () {
    $ctx = reservationSetup(2);
    reserve($ctx, inHours(24), inHours(72));
    reserve($ctx, inHours(48), inHours(96));

    expect(fn () => reserve($ctx, inHours(60), inHours(70)))
        ->toThrow(ValidationException::class, 'Não há viaturas disponíveis desta categoria');

    // Fora do período ocupado há lugar.
    expect(reserve($ctx, inHours(200), inHours(220))->status)->toBe(ReservationStatus::Confirmed);
});

// T-03 / CA-02
test('the branch buffer separates consecutive rentals', function () {
    $ctx = reservationSetup(1);
    BranchReservationSettings::query()->create(['branch_id' => $ctx['branch']->id, 'buffer_minutes' => 120]);
    reserve($ctx, inHours(24), inHours(48));

    expect(fn () => reserve($ctx, inHours(49), inHours(60)))->toThrow(ValidationException::class);
    expect(reserve($ctx, inHours(50), inHours(60))->status)->toBe(ReservationStatus::Confirmed);
});

// T-05 / CA-04
test('pending reservations hold capacity until they expire', function () {
    $ctx = reservationSetup(1);
    BranchReservationSettings::query()->create(['branch_id' => $ctx['branch']->id, 'pending_hold_minutes' => 60]);
    $pending = reserve($ctx, inHours(48), inHours(72), confirm: false);

    expect($pending->status)->toBe(ReservationStatus::Pending)
        ->and($pending->hold_expires_at->equalTo(now()->addHour()))->toBeTrue();
    expect(fn () => reserve($ctx, inHours(50), inHours(60)))->toThrow(ValidationException::class);

    $this->travel(61)->minutes();
    $other = reserve($ctx, inHours(48), inHours(70));
    expect($other->status)->toBe(ReservationStatus::Confirmed);

    $this->artisan('reservations:expire')->assertSuccessful();
    $pending->refresh();
    expect($pending->status)->toBe(ReservationStatus::Cancelled)
        ->and($pending->expired)->toBeTrue()
        ->and($pending->penalty_amount)->toBeNull();

    expect(fn () => app(ConfirmReservation::class)->handle($pending, admin()))->toThrow(ValidationException::class);
});

// T-02 / CA-05
test('a model reservation only uses vehicles of that model', function () {
    $ctx = reservationSetup(0);
    [$m1, $m2] = VehicleModel::factory()->count(2)->create();
    vehicleIn($ctx['branch'], ['category_id' => $ctx['category']->id, 'model_id' => $m1->id]);
    vehicleIn($ctx['branch'], ['category_id' => $ctx['category']->id, 'model_id' => $m2->id]);

    reserve($ctx, inHours(24), inHours(48), overrides: ['model_id' => $m1->id]);

    expect(fn () => reserve($ctx, inHours(30), inHours(40), overrides: ['model_id' => $m1->id]))
        ->toThrow(ValidationException::class, 'deste modelo');
    expect(reserve($ctx, inHours(30), inHours(40))->status)->toBe(ReservationStatus::Confirmed);
    expect(fn () => reserve($ctx, inHours(30), inHours(40)))->toThrow(ValidationException::class);
});

// T-02 / CA-06
test('vehicles in maintenance, rented or retired do not count', function () {
    $ctx = reservationSetup(0);
    vehicleIn($ctx['branch'], ['category_id' => $ctx['category']->id, 'status_id' => unavailableStatus('maintenance')->id]);
    vehicleIn($ctx['branch'], ['category_id' => $ctx['category']->id, 'status_id' => systemStatus(SystemStatus::Retired)->id]);
    vehicleIn($ctx['branch'], ['category_id' => $ctx['category']->id, 'status_id' => systemStatus(SystemStatus::Rented)->id]);

    expect(fn () => reserve($ctx, inHours(24), inHours(48)))->toThrow(ValidationException::class);
});

// T-06 / CA-07, CA-08
test('blocked customers cannot book and ineligible customers cannot confirm', function () {
    $ctx = reservationSetup(1);
    $blocked = customerIn($ctx['branch'], ['status' => 'blocked']);
    expect(fn () => reserve([...$ctx, 'customer' => $blocked], inHours(24), inHours(48)))->toThrow(ValidationException::class);

    $expired = customerIn($ctx['branch']);
    $expired->individual->update(['id_document_expires_on' => now()->subDay()->toDateString()]);
    $pending = reserve([...$ctx, 'customer' => $expired], inHours(24), inHours(48), confirm: false);

    expect(fn () => app(ConfirmReservation::class)->handle($pending, admin()))
        ->toThrow(ValidationException::class, 'Documento de identificação expirado');
    expect($pending->fresh()->status)->toBe(ReservationStatus::Pending);

    $other = customerIn(Branch::factory()->create());
    expect(fn () => reserve([...$ctx, 'customer' => $other], inHours(24), inHours(48)))
        ->toThrow(ValidationException::class, 'pertencer à delegação');
});

// T-07 / CA-09, CA-10
test('the price is a snapshot and is recalculated only when pricing fields change', function () {
    $ctx = reservationSetup(1);
    $r = reserve($ctx, inHours(24), inHours(72)); // 2 dias × 20.000

    expect($r->total)->toBe(kz(40000))
        ->and($r->quote['lines'][0]['description'])->toBe('Aluguer de 2 dias')
        ->and($r->rate_plan_item_id)->not->toBeNull()
        ->and($r->confirmed_at)->not->toBeNull();

    RatePlanBand::query()->where('unit', 'day')->where('from_hours', 24)->update(['amount' => kz(25000)]);
    $by = userWithRole(Role::CounterAgent, [$ctx['branch']]);
    $save = app(SaveReservation::class);

    $base = reservationPayload($ctx, inHours(24), inHours(72), ['notes' => 'Cliente chega de avião']);
    [$same] = $save->handle($base, $by, $r->fresh());
    expect($same->total)->toBe(kz(40000));

    [$changed] = $save->handle([...$base, 'return_at' => inHours(96)], $by, $r->fresh()); // 3 dias × 18.000
    expect($changed->total)->toBe(kz(54000));
    Notification::assertSentTo(new ReservationRecipient($ctx['customer']->id), ReservationNotice::class, fn (ReservationNotice $n) => $n->kind === ReservationNotice::CHANGED);
});

// T-08 / CA-11
test('manual discount is limited by role, requires a reason and is audited', function () {
    $ctx = reservationSetup(1);
    $counter = userWithRole(Role::CounterAgent, [$ctx['branch']]);

    $this->actingAs($counter)
        ->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(72), ['manual_discount' => '10', 'discount_reason' => 'Cliente frequente', 'confirm' => true]))
        ->assertSessionHasErrors(['manual_discount_bp' => 'O desconto máximo para o seu perfil é 5%.']);

    $this->actingAs($counter)
        ->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(72), ['manual_discount' => '5']))
        ->assertSessionHasErrors('discount_reason');

    $this->actingAs($counter)
        ->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(72), ['manual_discount' => '5', 'discount_reason' => 'Cliente frequente', 'confirm' => true]))
        ->assertSessionHasNoErrors();

    $r = Reservation::query()->latest('id')->firstOrFail();
    expect($r->manual_discount_bp)->toBe(500)
        ->and($r->total)->toBe(kz(38000))
        ->and(collect($r->quote['lines'])->firstWhere('type', 'discount')['description'])->toBe('Desconto manual (5 %)');

    $this->assertDatabaseHas('activity_log', ['subject_type' => $r->getMorphClass(), 'subject_id' => $r->id, 'causer_id' => $counter->id]);
});

// T-09 / CA-12
test('cancellation penalty applies inside the paid window only', function () {
    $ctx = reservationSetup(2);
    BranchReservationSettings::query()->create([
        'branch_id' => $ctx['branch']->id, 'free_cancellation_hours' => 24, 'cancellation_fee_type' => 'percent', 'cancellation_fee_bp' => 2000,
    ]);
    $late = reserve($ctx, inHours(10), inHours(58));
    $early = reserve($ctx, inHours(48), inHours(96));
    $pending = reserve($ctx, inHours(200), inHours(220), confirm: false);
    $by = admin();

    $late = app(CancelReservation::class)->handle($late, 'Mudança de planos', $by);
    $early = app(CancelReservation::class)->handle($early, 'Mudança de planos', $by);
    $pending = app(CancelReservation::class)->handle($pending, 'Desistiu', $by);

    expect($late->status)->toBe(ReservationStatus::Cancelled)
        ->and($late->penalty_amount)->toBe(intdiv($late->total * 2000, 10000))
        ->and($late->penalty_currency)->toBe('AOA')
        ->and($early->penalty_amount)->toBeNull()
        ->and($pending->penalty_amount)->toBeNull();

    Notification::assertSentTimes(ReservationNotice::class, 4); // 2 confirmações + 2 cancelamentos de confirmadas
    expect(fn () => app(CancelReservation::class)->handle($late, 'Outra vez', $by))->toThrow(ValidationException::class);
});

// T-09 / CA-13
test('no-show can be marked only after pickup plus tolerance', function () {
    $ctx = reservationSetup(1);
    BranchReservationSettings::query()->create([
        'branch_id' => $ctx['branch']->id, 'no_show_after_minutes' => 60, 'no_show_fee_type' => 'fixed', 'no_show_fee_amount' => kz(5000),
    ]);
    $r = reserve($ctx, inHours(2), inHours(26));

    $this->travel(150)->minutes();
    expect(fn () => app(MarkNoShow::class)->handle($r, admin()))->toThrow(ValidationException::class, 'a partir de');

    $this->travel(31)->minutes();
    $r = app(MarkNoShow::class)->handle($r, admin());
    expect($r->status)->toBe(ReservationStatus::NoShow)
        ->and($r->penalty_amount)->toBe(kz(5000))
        ->and($r->penalty_currency)->toBe('AOA');
});

// T-10 / CA-14
test('reservations are isolated by branch and permission', function () {
    $ctx = reservationSetup(1);
    $r = reserve($ctx, inHours(24), inHours(48));
    $elsewhere = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);
    $fleetTech = userWithRole(Role::FleetTechnician, [$ctx['branch']]);
    $central = userWithRole(Role::ReservationsAgent);

    // Reservas de outras delegações ficam fora do âmbito (BranchScope): não existem para o utilizador.
    $this->actingAs($elsewhere)->get(route('reservations.show', $r))->assertNotFound();
    $this->actingAs($elsewhere)->post(route('reservations.cancel', $r), ['reason' => 'Teste'])->assertNotFound();
    $this->actingAs($elsewhere)->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(48)))->assertSessionHasErrors('branch_id');
    $this->actingAs($fleetTech)->get(route('reservations.index'))->assertForbidden();

    $this->actingAs($central)->get(route('reservations.show', $r))->assertOk();
    $this->actingAs(userWithRole(Role::Auditor))->get(route('reservations.index'))->assertOk();
    $this->actingAs(userWithRole(Role::Auditor))->post(route('reservations.cancel', $r), ['reason' => 'Teste'])->assertForbidden();
});

// T-11 / CA-15
test('the customer is emailed on confirmation', function () {
    $ctx = reservationSetup(1);
    $pending = reserve($ctx, inHours(24), inHours(48), confirm: false);
    Notification::assertNothingSent();

    app(ConfirmReservation::class)->handle($pending, admin());
    Notification::assertSentTo(new ReservationRecipient($ctx['customer']->id), ReservationNotice::class, function (ReservationNotice $n, array $channels, ReservationRecipient $to) use ($ctx, $pending) {
        // O email é resolvido no envio; a notificação em fila só leva IDs.
        return $n->kind === ReservationNotice::CONFIRMED && $n->reservationId === $pending->id
            && $to->routeNotificationForMail() === $ctx['customer']->email
            && ! str_contains(serialize($n).serialize($to), $ctx['customer']->email);
    });
});

// T-12 / CA-16
test('advance limits come from the branch', function () {
    $ctx = reservationSetup(1);
    BranchReservationSettings::query()->create(['branch_id' => $ctx['branch']->id, 'max_advance_days' => 365, 'min_advance_minutes' => 60]);

    expect(fn () => reserve($ctx, inHours(400 * 24), inHours(401 * 24)))->toThrow(ValidationException::class, '365 dias');
    expect(fn () => reserve($ctx, inHours(0.5), inHours(24)))->toThrow(ValidationException::class, '60 minutos');
    expect(fn () => reserve($ctx, inHours(-2), inHours(24)))->toThrow(ValidationException::class);
});

// CA-17
test('one-way without the configured extra is accepted with a warning', function () {
    $ctx = reservationSetup(1);
    $extra = Extra::query()->create(['branch_id' => $ctx['branch']->id, 'code' => 'ONEWAY', 'name' => 'Devolução noutra delegação', 'charge_unit' => 'rental', 'amount' => kz(15000)]);
    BranchReservationSettings::query()->create(['branch_id' => $ctx['branch']->id, 'one_way_extra_id' => $extra->id]);
    $other = Branch::factory()->create();

    [, $warnings] = app(SaveReservation::class)->handle(reservationPayload($ctx, inHours(24), inHours(48), ['return_branch_id' => $other->id]), admin(), null, true);
    expect($warnings)->toContain('Devolução noutra delegação sem o extra correspondente.');

    [$r, $warnings] = app(SaveReservation::class)->handle(
        reservationPayload($ctx, inHours(100), inHours(124), ['return_branch_id' => $other->id, 'extras' => [$extra->id => 1]]), admin(), null, true);
    expect($warnings)->toBe([])->and($r->total)->toBe(kz(20000 + 15000));
});

// T-13 / RN-06
test('an assigned vehicle cannot be double booked', function () {
    $ctx = reservationSetup(2);
    [$v1, $v2] = $ctx['vehicles'];
    $a = reserve($ctx, inHours(24), inHours(48), overrides: ['vehicle_id' => $v1->id]);
    $b = reserve($ctx, inHours(30), inHours(40));

    expect($a->vehicle_id)->toBe($v1->id);
    expect(fn () => app(AssignVehicle::class)->handle($b, $v1->id))->toThrow(ValidationException::class, 'não está livre');

    $b = app(AssignVehicle::class)->handle($b, $v2->id);
    expect($b->vehicle_id)->toBe($v2->id);

    // R18: viatura com reserva activa atribuída não é transferida.
    expect(fn () => app(RequestTransfer::class)->handle($v1, Branch::factory()->create(), null, null, admin()))
        ->toThrow(ValidationException::class, 'reserva activa');
});

// T-14 / RN-20
test('final reservations cannot be changed', function () {
    $ctx = reservationSetup(1);
    $r = app(CancelReservation::class)->handle(reserve($ctx, inHours(24), inHours(48)), 'Desistiu', admin());

    expect(fn () => app(SaveReservation::class)->handle(reservationPayload($ctx, inHours(24), inHours(48)), admin(), $r))
        ->toThrow(ValidationException::class, 'já não pode ser alterada');
    expect(fn () => app(ConfirmReservation::class)->handle($r, admin()))->toThrow(ValidationException::class);
    expect(fn () => app(MarkNoShow::class)->handle($r, admin()))->toThrow(ValidationException::class);
});

// T-15 / RN-19
test('numbers are sequential per branch and year', function () {
    $ctx = reservationSetup(3);
    $numbers = [reserve($ctx, inHours(24), inHours(48))->number, reserve($ctx, inHours(24), inHours(48), confirm: false)->number];
    $code = $ctx['branch']->code;

    expect($numbers)->toBe(["{$code}-2027-000001", "{$code}-2027-000002"]);
});

// T-04 / CA-03: a gravação bloqueia a linha (delegação, categoria); outra transacção fica à espera.
test('saving locks the branch and category row', function () {
    $ctx = reservationSetup(1);
    $default = config('database.default');
    config(['database.connections.probe' => config("database.connections.{$default}")]);

    DB::transaction(function () use ($ctx) {
        app(ReservationGuard::class)->lock($ctx['branch']->id, [$ctx['category']->id]);

        expect(fn () => DB::connection('probe')->select(
            'select * from reservation_locks where branch_id = ? and category_id = ? for update nowait',
            [$ctx['branch']->id, $ctx['category']->id],
        ))->toThrow(QueryException::class);
    });

    DB::connection('probe')->disconnect();
});

// RF-02
test('check endpoint previews availability and price without saving', function () {
    $ctx = reservationSetup(1);
    $counter = userWithRole(Role::CounterAgent, [$ctx['branch']]);

    $this->actingAs($counter)->postJson(route('reservations.check'), reservationPayload($ctx, inHours(24), inHours(72)))
        ->assertOk()->assertJson(['available' => true, 'quote' => ['total' => kz(40000)]]);

    reserve($ctx, inHours(24), inHours(72));
    $this->actingAs($counter)->postJson(route('reservations.check'), reservationPayload($ctx, inHours(30), inHours(40)))
        ->assertOk()->assertJsonPath('available', false)->assertJsonPath('errors.category_id', 'Não há viaturas disponíveis desta categoria para o período escolhido.');

    expect(Reservation::query()->count())->toBe(1);
});

// RF-03, RF-05: fluxo HTTP de criação e alteração.
test('counter agent creates and edits a reservation through the pages', function () {
    $ctx = reservationSetup(1);
    $counter = userWithRole(Role::CounterAgent, [$ctx['branch']]);

    $this->actingAs($counter)->get(route('reservations.create'))->assertOk();
    $this->actingAs($counter)->post(route('reservations.store'), reservationPayload($ctx, inHours(24), inHours(48)))
        ->assertSessionHasNoErrors()->assertRedirect();

    $r = Reservation::query()->firstOrFail();
    expect($r->status)->toBe(ReservationStatus::Pending);

    $this->actingAs($counter)->get(route('reservations.show', $r))->assertOk();
    $this->actingAs($counter)->get(route('reservations.edit', $r))->assertOk();
    $this->actingAs($counter)->put(route('reservations.update', $r), reservationPayload($ctx, inHours(24), inHours(72)))
        ->assertSessionHasErrors(['branch_id', 'customer_id']); // imutáveis (RN-12)

    $payload = reservationPayload($ctx, inHours(24), inHours(72));
    unset($payload['branch_id'], $payload['customer_id']);
    $this->actingAs($counter)->put(route('reservations.update', $r), $payload)->assertSessionHasNoErrors();
    $this->actingAs($counter)->post(route('reservations.confirm', $r))->assertSessionHasNoErrors();

    expect($r->fresh()->status)->toBe(ReservationStatus::Confirmed)->and($r->fresh()->total)->toBe(kz(40000));
    $this->actingAs($counter)->get(route('reservations.index', ['search' => $ctx['customer']->name]))->assertOk();
    $this->actingAs($counter)->get(route('reservations.availability'))->assertOk();
});

// RF-13, RF-14
test('settings and discount limits are managed by the right roles', function () {
    $branch = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$branch]);
    $counter = userWithRole(Role::CounterAgent, [$branch]);
    $payload = [
        'branch_id' => $branch->id, 'buffer_minutes' => 90, 'pending_hold_minutes' => 720, 'min_advance_minutes' => 0, 'max_advance_days' => 180,
        'no_show_after_minutes' => 60, 'free_cancellation_hours' => 48, 'cancellation_fee_type' => 'percent', 'cancellation_fee_percent' => '15',
        'no_show_fee_type' => 'fixed', 'no_show_fee_value' => '10 000,00', 'fee_currency' => 'AOA',
    ];

    $this->actingAs($counter)->put(route('reservations.settings.update'), $payload)->assertForbidden();
    $this->actingAs($manager)->put(route('reservations.settings.update'), $payload)->assertSessionHasNoErrors();

    $s = BranchReservationSettings::forBranch($branch->id);
    expect($s->buffer_minutes)->toBe(90)->and($s->cancellation_fee_bp)->toBe(1500)->and($s->no_show_fee_amount)->toBe(kz(10000));

    $this->actingAs($manager)->put(route('reservations.discount-limits.update'), ['limits' => ['counter-agent' => '7']])->assertForbidden();
    $this->actingAs(admin())->put(route('reservations.discount-limits.update'), ['limits' => ['counter-agent' => '7,5']])->assertSessionHasNoErrors();
    $this->assertDatabaseHas('reservation_discount_limits', ['role' => 'counter-agent', 'max_bp' => 750]);
    $this->assertDatabaseHas('activity_log', ['log_name' => 'reservations', 'event' => 'discount-limits-updated']);
    $this->actingAs($manager)->get(route('reservations.settings.edit'))->assertOk();
});

test('a vehicle that is no longer available cannot be assigned', function () {
    $ctx = reservationSetup(2);
    $r = reserve($ctx, inHours(24), inHours(48));
    Vehicle::query()->whereKey($ctx['vehicles'][0]->id)->update(['status_id' => unavailableStatus('maintenance')->id]);

    expect(fn () => app(AssignVehicle::class)->handle($r, $ctx['vehicles'][0]->id))->toThrow(ValidationException::class);
});
