<?php

namespace App\Modules\Identity\Http\Middleware;

use App\Models\User;
use Closure;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * MFA obrigatório para papéis privilegiados (D4 / RF-11 / CA-05). Aplicado às rotas da aplicação;
 * as rotas de definições de segurança ficam de fora para permitir configurar o MFA.
 */
class RequireMfa
{
    public function handle(Request $request, Closure $next): Response
    {
        $user = $request->user();

        if ($user instanceof User && ($user->role()?->requiresMfa() ?? false) && ! $user->hasMfaConfigured()) {
            Inertia::flash('toast', [
                'type' => 'warning',
                'message' => 'O seu perfil exige autenticação em dois passos. Configure-a para continuar.',
            ]);

            return redirect()->route('security.edit');
        }

        return $next($request);
    }
}
