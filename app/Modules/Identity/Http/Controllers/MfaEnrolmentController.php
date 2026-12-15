<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Application\MfaEnrolment;
use App\Modules\Identity\Notifications\MfaEnrolmentLink;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** RN-12 / CA-11: configuração inicial do MFA só com prova de posse do email. */
class MfaEnrolmentController extends Controller
{
    private const string SENT = 'mfa_enrolment_sent';

    public function show(Request $request, MfaEnrolment $enrolment): Response|RedirectResponse
    {
        $user = $this->user($request);

        if (! MfaEnrolment::required($user)) {
            return to_route('dashboard');
        }

        if ($enrolment->allowed($user)) {
            return to_route('security.edit');
        }

        // Primeiro acesso nesta sessão: enviar automaticamente.
        if (! $request->session()->has(self::SENT)) {
            $this->send($request);
        }

        return Inertia::render('auth/mfa-enrolment', [
            'email' => $user->email,
            'status' => $request->session()->get('status'),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        if (MfaEnrolment::required($this->user($request))) {
            $this->send($request);
        }

        return back()->with('status', 'Enviámos um novo link para o seu email.');
    }

    public function verify(Request $request, User $user, MfaEnrolment $enrolment): RedirectResponse
    {
        abort_unless($this->user($request)->is($user), 403);

        $enrolment->grant($user);

        return to_route('security.edit');
    }

    private function send(Request $request): void
    {
        $user = $this->user($request);
        $user->notify(new MfaEnrolmentLink);
        $request->session()->put(self::SENT, true);

        activity('security')->event('mfa-enrolment-link')->causedBy($user)->performedOn($user)->log('Link de configuração de MFA enviado');
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
