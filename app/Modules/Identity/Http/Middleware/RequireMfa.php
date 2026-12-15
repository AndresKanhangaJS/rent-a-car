<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use App\Modules\Identity\Application\MfaEnrolment;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * MFA obrigatório para papéis privilegiados (D4 / RF-11 / CA-05). Aplicado às rotas da aplicação.
 * A configuração inicial exige prova de posse do email (RN-12 — GuardMfaEnrolment).
 */
class RequireMfa
{
    public function __construct(private readonly MfaEnrolment $enrolment) {}

    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && MfaEnrolment::required($user)) {
            if (! $this->enrolment->allowed($user)) {
                return to_route('mfa-enrolment.show');
            }

            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'O seu perfil exige autenticação em dois passos. Configure-a para continuar.',
            ]);

            return to_route('security.edit');
        }

        return $next($request);
    }
}
