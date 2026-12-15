<?php

use App\Modules\Audit\Domain\Models\AuditEntry;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Identity\Notifications\MfaEnrolmentLink;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\URL;
use Inertia\Testing\AssertableInertia as Assert;

beforeEach(function () {
    Notification::fake();
    config(['auth.mfa_enrolment_email_proof' => true]);
});

test('without email proof enabled, privileged users go straight to MFA setup', function () {
    config(['auth.mfa_enrolment_email_proof' => false]);
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);

    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
    $this->actingAs($admin)->get(route('mfa-enrolment.show'))->assertRedirect(route('security.edit'));
    $this->actingAs($admin)->withSession(['auth.password_confirmed_at' => time()])
        ->postJson(route('two-factor.enable'))->assertOk();

    Notification::assertNothingSent();
});

function confirmedPassword(): array
{
    return ['auth.password_confirmed_at' => time()];
}

// T-14 / CA-11 / RN-12
test('password alone is not enough to set up MFA on a privileged account', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);

    $this->actingAs($admin)->withSession(confirmedPassword())
        ->get(route('security.edit'))->assertRedirect(route('mfa-enrolment.show'));

    $this->actingAs($admin)->withSession(confirmedPassword())
        ->postJson(route('two-factor.enable'))->assertForbidden();

    $this->actingAs($admin)->withSession(confirmedPassword())
        ->getJson(route('passkey.registration-options'))->assertForbidden();

    expect($admin->fresh()->two_factor_secret)->toBeNull();
});

test('the enrolment page emails a signed link once per session and audits it', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);

    $this->actingAs($admin)->get(route('mfa-enrolment.show'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('auth/mfa-enrolment')->where('email', $admin->email));
    $this->actingAs($admin)->get(route('mfa-enrolment.show'))->assertOk();

    Notification::assertSentToTimes($admin, MfaEnrolmentLink::class, 1);
    expect(AuditEntry::query()->where('event', 'mfa-enrolment-link')->count())->toBe(1);
});

test('the signed email link allows MFA setup in that browser session', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);
    $url = URL::temporarySignedRoute('mfa-enrolment.verify', now()->addMinutes(30), ['user' => $admin->id]);

    $this->actingAs($admin)->get($url)->assertRedirect(route('security.edit'));

    $this->actingAs($admin)->withSession(confirmedPassword())
        ->get(route('security.edit'))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('canDisableTwoFactor', false));
    $this->actingAs($admin)->withSession(confirmedPassword())
        ->postJson(route('two-factor.enable'))->assertOk();

    // Enquanto não confirmar o TOTP, a aplicação continua bloqueada (mas encaminha para a configuração).
    $this->actingAs($admin)->get(route('dashboard'))->assertRedirect(route('security.edit'));
});

test('signed enrolment links are bound to the signed-in user and expire', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false);
    $other = userWithRole(Role::Management, withMfa: false);

    $forOther = URL::temporarySignedRoute('mfa-enrolment.verify', now()->addMinutes(30), ['user' => $other->id]);
    $this->actingAs($admin)->get($forOther)->assertForbidden();

    $expired = URL::temporarySignedRoute('mfa-enrolment.verify', now()->subMinute(), ['user' => $admin->id]);
    $this->actingAs($admin)->get($expired)->assertForbidden();

    $this->actingAs($admin)->get(route('mfa-enrolment.verify', ['user' => $admin->id]))->assertForbidden();
});

test('accepting the invitation allows MFA setup in the same browser session', function () {
    $admin = userWithRole(Role::SystemAdministrator, withMfa: false, attributes: ['activated_at' => null]);
    $token = Password::broker('invitations')->createToken($admin);

    $this->post(route('invitation.store'), [
        'token' => $token, 'email' => $admin->email, 'password' => 'Nova-Password-Segura-2026', 'password_confirmation' => 'Nova-Password-Segura-2026',
    ])->assertRedirect(route('login'));

    $this->post(route('login.store'), ['email' => $admin->email, 'password' => 'Nova-Password-Segura-2026']);
    $this->get(route('dashboard'))->assertRedirect(route('security.edit'));

    Notification::assertNotSentTo($admin, MfaEnrolmentLink::class);
});

test('privileged roles cannot disable two factor authentication', function () {
    $admin = admin();

    $this->actingAs($admin)->withSession(confirmedPassword())
        ->deleteJson(route('two-factor.disable'))->assertForbidden();

    expect($admin->fresh()->two_factor_confirmed_at)->not->toBeNull();

    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()], withMfa: true);
    $this->actingAs($agent)->withSession(confirmedPassword())
        ->deleteJson(route('two-factor.disable'))->assertOk();
});

test('non privileged users are sent away from the enrolment page', function () {
    $agent = userWithRole(Role::CounterAgent, [Branch::factory()->create()]);

    $this->actingAs($agent)->get(route('mfa-enrolment.show'))->assertRedirect(route('dashboard'));
    Notification::assertNothingSent();
});
