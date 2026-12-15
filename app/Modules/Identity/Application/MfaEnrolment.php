<?php

namespace App\Modules\Identity\Application;

use App\Models\User;
use Illuminate\Contracts\Session\Session;

/**
 * RN-12: autorização (por sessão do browser, 30 min) para configurar o MFA inicial.
 * Concedida apenas com prova de posse do email: convite aceite ou link assinado enviado por email.
 */
class MfaEnrolment
{
    private const string KEY = 'mfa_enrolment';

    public const int MINUTES = 30;

    public function __construct(private readonly Session $session) {}

    public static function required(?User $user): bool
    {
        return $user !== null && self::enforcedFor($user) && ! $user->hasMfaConfigured();
    }

    /** O papel do utilizador exige MFA e a regra está activa (config auth.mfa_enforced). */
    public static function enforcedFor(User $user): bool
    {
        return config('auth.mfa_enforced') && ($user->role()?->requiresMfa() ?? false);
    }

    public function grant(User $user): void
    {
        $this->session->put(self::KEY, ['user' => $user->id, 'until' => now()->addMinutes(self::MINUTES)->getTimestamp()]);
    }

    public function allowed(User $user): bool
    {
        if (! config('auth.mfa_enrolment_email_proof')) {
            return true;
        }

        $grant = $this->session->get(self::KEY);

        return is_array($grant)
            && ($grant['user'] ?? null) === $user->id
            && ($grant['until'] ?? 0) >= now()->getTimestamp();
    }
}
