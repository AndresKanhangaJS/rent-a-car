<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Domain\Models\Branch;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Passkey;
use Laravel\Passkeys\Passkeys;

// T-08 / CA-05 / D4
test('privileged roles without MFA cannot access the application', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    $this->actingAs($admin)->get(route('admin.users.index'))->assertRedirect(route('security.edit'));
});

test('privileged roles with MFA and non privileged roles access normally', function () {
    $this->actingAs(admin())->get(route('dashboard'))->assertOk();

    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()], withMfa: false);
    $this->actingAs($agent)->get(route('dashboard'))->assertOk();
});

// T-09 / RF-08
test('active branch can only be switched to an accessible branch', function () {
    $mine = Branch::factory()->create(['name' => 'A Minha']);
    $second = Branch::factory()->create(['name' => 'B Segunda']);
    $notMine = Branch::factory()->create();
    $agent = userWithRole(Role::CounterAgent, [$mine, $second]);

    $this->actingAs($agent)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page
            ->where('auth.activeBranch.id', $mine->id)
            ->has('auth.branches', 2)
            ->where('auth.role.value', Role::CounterAgent->value));

    $this->actingAs($agent)->put(route('active-branch.update'), ['branch_id' => $notMine->id])->assertForbidden();
    $this->actingAs($agent)->put(route('active-branch.update'), ['branch_id' => null])->assertForbidden();

    $this->actingAs($agent)->put(route('active-branch.update'), ['branch_id' => $second->id])->assertRedirect();
    $this->actingAs($agent)->get(route('dashboard'))
        ->assertInertia(fn (Assert $page) => $page->where('auth.activeBranch.id', $second->id));
});

test('global roles may select all branches', function () {
    Branch::factory()->count(2)->create();

    $this->actingAs(admin())->put(route('active-branch.update'), ['branch_id' => null])->assertRedirect();
});

// T-10 / CA-06
test('authentication events are audited with ip address', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'wrong-password']);
    $this->post(route('login.store'), ['email' => $user->email, 'password' => 'password']);

    $failed = AuditEntry::query()->where('event', 'login-failed')->firstOrFail();
    $login = AuditEntry::query()->where('event', 'login')->firstOrFail();

    expect($failed->log_name)->toBe('security')
        ->and($failed->properties['email'])->toBe($user->email)
        ->and(json_encode($failed->properties))->not->toContain('wrong-password')
        ->and($login->causer_id)->toBe($user->id)
        ->and($login->ip_address)->not->toBeNull()
        ->and($user->fresh()->last_login_at)->not->toBeNull();
});

test('audit log is visible to auditors only and entries are immutable', function () {
    $auditor = userWithRole(Role::Auditor);
    activity('administration')->log('Teste');

    $this->actingAs($auditor)->get(route('admin.audit.index'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('admin/audit/index')->has('entries.data'));

    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);
    $this->actingAs($agent)->get(route('admin.audit.index'))->assertForbidden();

    $entry = AuditEntry::query()->firstOrFail();
    expect(fn () => $entry->update(['description' => 'adulterado']))->toThrow(LogicException::class)
        ->and(fn () => $entry->delete())->toThrow(LogicException::class);
});

test('audit log filters by event and date range', function () {
    activity('security')->event('login')->log('Sessão iniciada');
    activity('administration')->event('updated')->log('Alteração');

    $this->actingAs(userWithRole(Role::Auditor))
        ->get(route('admin.audit.index', ['event' => 'login', 'from' => now('Africa/Luanda')->subDay()->toDateString(), 'to' => now('Africa/Luanda')->toDateString()]))
        ->assertInertia(fn (Assert $page) => $page->has('entries.data', 1)->where('entries.data.0.event', 'login'));

    $this->actingAs(userWithRole(Role::Auditor))
        ->get(route('admin.audit.index', ['from' => '2026-12-10', 'to' => '2026-12-01']))
        ->assertSessionHasErrors('to');
});

test('horizon dashboard is restricted to administrators', function () {
    $this->actingAs(admin())->get('/horizon')->assertOk();
    $this->actingAs(userWithRole(Role::Auditor))->get('/horizon')->assertForbidden();
});

test('roles matrix lists every role', function () {
    $this->actingAs(userWithRole(Role::Auditor))
        ->get(route('admin.roles.index'))
        ->assertInertia(fn (Assert $page) => $page->component('admin/roles/index')->has('roles', count(Role::cases())));
});

test('a passkey alone does not satisfy the MFA requirement', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);
    $admin->passkeys()->forceCreate(['name' => 'Chave', 'credential_id' => 'cred-'.$admin->id, 'credential' => []]);

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

test('horizon requires completed MFA for privileged roles', function () {
    $this->actingAs(userWithRole(Role::SystemAdministrator, withMfa: false))
        ->get('/horizon')->assertRedirect(route('security.edit'));
});

test('denied access is audited', function () {
    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($agent)->get(route('admin.users.index'))->assertForbidden();

    $entry = AuditEntry::query()->where('event', 'access-denied')->firstOrFail();
    expect($entry->causer_id)->toBe($agent->id)
        ->and($entry->properties['route'])->toBe('admin.users.index');
});

test('password reset link response does not reveal whether the email exists and is throttled', function () {
    $known = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $a = $this->post(route('password.email'), ['email' => $known->email]);
    $b = $this->post(route('password.email'), ['email' => 'ninguem@example.test']);

    $a->assertSessionHasNoErrors()->assertSessionHas('status');
    $b->assertSessionHasNoErrors()->assertSessionHas('status', session('status'));

    foreach (range(1, 4) as $i) {
        $this->post(route('password.email'), ['email' => 'ninguem@example.test']);
    }
    $this->post(route('password.email'), ['email' => 'ninguem@example.test'])->assertStatus(429);
});

test('inactive users cannot sign in with a passkey', function () {
    $user = userWithRole(Role::CounterAgent, [Branch::factory()->create()], attributes: ['is_active' => false]);

    expect(Passkeys::allowsLogin(request(), new Passkey()->forceFill(['user_id' => $user->id])->setRelation('user', $user)))->toBeFalse();
});

test('MFA requirement can be switched off for local development only via config', function () {
    config(['auth.mfa_enforced' => false]);
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);

    $this->actingAs($admin)->get(route('dashboard'))->assertOk();
    $this->actingAs($admin)->get(route('admin.users.index'))->assertOk();
});
