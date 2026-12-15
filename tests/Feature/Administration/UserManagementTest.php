<?php

use App\Models\User;
use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Identity\Application\Actions\ChangeUserStatus;
use App\Modules\Identity\Application\Actions\UpdateUser;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Identity\Notifications\UserInvitation;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Password;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;

// T-04 / CA-02
test('administrator creates a user who receives an invitation and activates the account', function () {
    Notification::fake();
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('admin.users.store'), [
            'name' => 'Maria Agente',
            'email' => 'Maria@Example.com',
            'role' => Role::CounterAgent->value,
            'branches' => [$branch->id],
        ])
        ->assertRedirect(route('admin.users.index'));

    $user = User::query()->where('email', 'maria@example.com')->firstOrFail();
    expect($user->role())->toBe(Role::CounterAgent)
        ->and($user->branches->modelKeys())->toBe([$branch->id])
        ->and($user->invited_at)->not->toBeNull()
        ->and($user->email_verified_at)->toBeNull();

    expect(AuditEntry::query()->where('event', 'access-changed')->where('subject_id', $user->id)->exists())->toBeTrue();

    $token = null;
    Notification::assertSentTo($user, UserInvitation::class, function (UserInvitation $n) use ($user, &$token) {
        $url = $n->toMail($user)->actionUrl;
        $token = basename(parse_url($url, PHP_URL_PATH));

        return str_contains($url, '/invitation/');
    });

    auth()->logout();

    $this->get(route('invitation.show', ['token' => $token, 'email' => $user->email]))
        ->assertInertia(fn (Assert $page) => $page->component('auth/accept-invitation'));

    $this->post(route('invitation.store'), [
        'token' => $token,
        'email' => $user->email,
        'password' => 'Nova-Password-Segura-2026',
        'password_confirmation' => 'Nova-Password-Segura-2026',
    ])->assertRedirect(route('login'));

    expect($user->fresh()->email_verified_at)->not->toBeNull();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'Nova-Password-Segura-2026'])
        ->assertRedirect(route('dashboard', absolute: false));
});

test('invalid invitation token is rejected', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->post(route('invitation.store'), [
        'token' => 'invalid', 'email' => $user->email, 'password' => 'Nova-Password-Segura-2026', 'password_confirmation' => 'Nova-Password-Segura-2026',
    ])->assertSessionHasErrors('email');
});

test('local roles require at least one branch and global roles get none', function () {
    Notification::fake();
    $branch = Branch::factory()->create();

    $this->actingAs(admin())
        ->post(route('admin.users.store'), ['name' => 'X', 'email' => 'x@example.com', 'role' => Role::FleetTechnician->value, 'branches' => []])
        ->assertSessionHasErrors('branches');

    $this->actingAs(admin())
        ->post(route('admin.users.store'), ['name' => 'Y', 'email' => 'y@example.com', 'role' => Role::Finance->value, 'branches' => [$branch->id]])
        ->assertSessionHasNoErrors();

    expect(User::query()->where('email', 'y@example.com')->first()->branches)->toBeEmpty();
});

test('users cannot be assigned to inactive branches', function () {
    Notification::fake();
    $inactive = Branch::factory()->inactive()->create();

    $this->actingAs(admin())
        ->post(route('admin.users.store'), ['name' => 'Z', 'email' => 'z@example.com', 'role' => Role::CounterAgent->value, 'branches' => [$inactive->id]])
        ->assertSessionHasErrors('branches.0');
});

// T-05 / CA-03 / RN-11
test('deactivated users are logged out on the next request and cannot log in', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($user)->get(route('dashboard'))->assertOk();

    $this->actingAs(admin())->patch(route('admin.users.status', $user), ['active' => false])->assertSessionHasNoErrors();

    $this->actingAs($user->fresh())->get(route('dashboard'))->assertRedirect(route('login'));
    $this->assertGuest();

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password'])
        ->assertSessionHasErrors(['email' => trans('auth.failed')]);
    $this->assertGuest();
});

// T-06 / CA-07 / RN-09 — via HTTP um administrador nunca se pode desactivar (RN-08), pelo que a regra
// protege sobretudo contra pedidos concorrentes; testa-se directamente nas Actions.
test('the only active administrator cannot be deactivated', function () {
    $only = admin();
    admin()->forceFill(['is_active' => false])->save();

    expect(fn () => app(ChangeUserStatus::class)->handle($only, false))->toThrow(ValidationException::class);
    expect($only->fresh()->is_active)->toBeTrue();
});

test('the only active administrator cannot be demoted', function () {
    $only = admin();
    $branch = Branch::factory()->create();

    expect(fn () => app(UpdateUser::class)->handle($only, $only->name, $only->email, Role::CounterAgent, [$branch->id], $only))
        ->toThrow(ValidationException::class);
    expect($only->fresh()->role())->toBe(Role::SystemAdministrator);
});

test('an administrator can be deactivated when another remains active', function () {
    $actor = admin();
    $other = admin();

    $this->actingAs($actor)->patch(route('admin.users.status', $other), ['active' => false])->assertSessionHasNoErrors();

    expect($other->fresh()->is_active)->toBeFalse();
});

// T-07 / CA-08 / RN-08
test('users cannot change their own status, role or branches', function () {
    $actor = admin();
    $branch = Branch::factory()->create();

    $this->actingAs($actor)->patch(route('admin.users.status', $actor), ['active' => false])->assertForbidden();

    $this->actingAs($actor)
        ->put(route('admin.users.update', $actor), ['name' => 'Novo Nome', 'email' => $actor->email, 'role' => Role::CounterAgent->value, 'branches' => [$branch->id]])
        ->assertForbidden();

    $this->actingAs($actor)
        ->put(route('admin.users.update', $actor), ['name' => 'Novo Nome', 'email' => $actor->email, 'role' => Role::SystemAdministrator->value, 'branches' => []])
        ->assertSessionHasNoErrors();

    expect($actor->fresh()->name)->toBe('Novo Nome');
});

// T-02 / T-03
test('branch managers only see users of their branches and cannot manage them', function () {
    $mine = Branch::factory()->create();
    $other = Branch::factory()->create();
    $manager = userWithRole(Role::BranchManager, [$mine]);
    $colleague = userWithRole(Role::CounterAgent, [$mine]);
    $stranger = userWithRole(Role::CounterAgent, [$other]);

    $this->actingAs($manager)
        ->get(route('admin.users.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->has('users.data', 2)
            ->where('can.create', false)
            ->where('users.data', fn ($users) => collect($users)->pluck('id')->sort()->values()->all() === collect([$manager->id, $colleague->id])->sort()->values()->all()));

    $this->actingAs($manager)->get(route('admin.users.edit', $stranger))->assertForbidden();
    $this->actingAs($manager)->get(route('admin.users.create'))->assertForbidden();
    $this->actingAs($manager)->patch(route('admin.users.status', $colleague), ['active' => false])->assertForbidden();
});

test('users listing has no N+1 queries across many users', function () {
    $branch = Branch::factory()->create();
    foreach (range(1, 15) as $i) {
        userWithRole(Role::CounterAgent, [$branch]);
    }

    // Model::shouldBeStrict() está activo em testes: lazy loading lançaria excepção.
    $this->actingAs(admin())
        ->get(route('admin.users.index', ['role' => Role::CounterAgent->value]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->has('users.data', 15));
});

test('counter agents cannot access user administration', function () {
    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($agent)->get(route('admin.users.index'))->assertForbidden();
    $this->actingAs($agent)->get(route('admin.roles.index'))->assertForbidden();
});

test('invitation cannot be resent to an account that already set its password', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);
    $user->forceFill(['email' => 'novo@example.test', 'email_verified_at' => null])->save();

    $this->actingAs(admin())->post(route('admin.users.invitation', $user))->assertStatus(422);
});

test('password reset tokens cannot be used as invitations', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()], attributes: ['activated_at' => null]);
    $resetToken = Password::broker()->createToken($user);

    $this->post(route('invitation.store'), [
        'token' => $resetToken, 'email' => $user->email, 'password' => 'Nova-Password-Segura-2026', 'password_confirmation' => 'Nova-Password-Segura-2026',
    ])->assertSessionHasErrors('email');
});
