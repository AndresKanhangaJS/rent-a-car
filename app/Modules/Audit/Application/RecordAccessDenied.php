<?php

namespace App\Modules\Audit\Application;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\Request;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;

/**
 * Spec §11: acessos negados (403) são auditados. Usado como callback de render (não devolve resposta).
 */
class RecordAccessDenied
{
    public function __invoke(HttpExceptionInterface $e, Request $request): null
    {
        if ($e->getStatusCode() !== 403) {
            return null;
        }

        $logger = activity('security')->event('access-denied')->withProperties([
            'method' => $request->method(),
            'path' => '/'.ltrim($request->path(), '/'),
            'route' => $request->route()?->getName(),
        ]);

        if ($request->user() instanceof Model) {
            $logger->causedBy($request->user());
        }

        $logger->log('Acesso negado');

        return null;
    }
}
