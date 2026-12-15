<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Application\MfaEnrolment;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * RN-12: as rotas (Fortify/Passkeys) de configuração inicial do MFA exigem prova de posse do email;
 * papéis com MFA obrigatório não podem desactivar o 2FA. Aplicado ao grupo `web` por nome de rota.
 */
class GuardMfaEnrolment
{
    private const array ENROLMENT_ROUTES = [
        'security.edit',
        'two-factor.enable',
        'two-factor.confirm',
        'two-factor.qr-code',
        'two-factor.secret-key',
        'two-factor.recovery-codes',
        'two-factor.regenerate-recovery-codes',
        'passkey.registration-options',
        'passkey.store',
    ];

    public function __construct(private readonly MfaEnrolment $enrolment) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();
        $route = $request->route()?->getName();

        if (! $user instanceof User || $route === null) {
            return $next($request);
        }

        if ($route === 'two-factor.disable' && MfaEnrolment::enforcedFor($user)) {
            abort(403, 'O seu perfil exige autenticação em dois passos; não pode ser desactivada.');
        }

        if (in_array($route, self::ENROLMENT_ROUTES, true) && MfaEnrolment::required($user) && ! $this->enrolment->allowed($user)) {
            return $request->isMethod('GET') && ! $request->expectsJson()
                ? to_route('mfa-enrolment.show')
                : abort(403, 'Confirme o seu email para configurar o MFA.');
        }

        return $next($request);
    }
}
