<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Application\Actions\SendInvitation;
use App\Modules\Identity\Application\MfaEnrolment;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Aceitação do convite: o colaborador define a password e a conta fica verificada (RF-04 / CA-02).
 */
class InvitationController extends Controller
{
    public function show(Request $request, string $token): Response
    {
        return Inertia::render('auth/accept-invitation', [
            'token' => $token,
            'email' => (string) $request->query('email', ''),
            'passwordRules' => PasswordRule::defaults()->toPasswordRulesString(),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ], [], ['password' => 'password']);

        $status = Password::broker(SendInvitation::BROKER)->reset(
            $request->only('email', 'password', 'password_confirmation', 'token'),
            function (User $user, string $password) {
                abort_unless($user->is_active && $user->activated_at === null, 403);

                $user->forceFill([
                    'password' => $password,
                    'activated_at' => now(),
                    'email_verified_at' => $user->email_verified_at ?? now(),
                    'remember_token' => Str::random(60),
                ])->save();

                event(new PasswordReset($user));

                // RN-12: o token do convite prova a posse do email → pode configurar o MFA nesta sessão.
                app(MfaEnrolment::class)->grant($user);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages(['email' => 'O convite é inválido ou expirou. Contacte o administrador.']);
        }

        return to_route('login')->with('status', 'Conta activada. Já pode iniciar sessão.');
    }
}
