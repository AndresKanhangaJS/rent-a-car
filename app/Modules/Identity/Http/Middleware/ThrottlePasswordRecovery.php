<?php

namespace App\Modules\Identity\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\Response;

/**
 * As rotas de recuperação de password do Fortify não têm rate limiting (ADR 005).
 * Limita por IP + email e, globalmente, por IP.
 */
class ThrottlePasswordRecovery
{
    private const array ROUTES = ['password.email', 'password.update'];

    public function handle(Request $request, Closure $next): Response
    {
        if (! $request->isMethod('POST') || ! in_array($request->route()?->getName(), self::ROUTES, true)) {
            return $next($request);
        }

        $ip = (string) $request->ip();
        $keys = [
            'password-recovery:'.$ip.'|'.Str::lower((string) $request->input('email')) => 5,
            'password-recovery-ip:'.$ip => 20,
        ];

        foreach ($keys as $key => $max) {
            if (RateLimiter::tooManyAttempts($key, $max)) {
                abort(429, 'Demasiadas tentativas. Tente novamente dentro de alguns minutos.');
            }
        }

        foreach (array_keys($keys) as $key) {
            RateLimiter::hit($key, 60);
        }

        return $next($request);
    }
}
