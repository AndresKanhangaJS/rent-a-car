<?php

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Customers\Application\Actions\CustomerDirectory;

/** Cópia dos dados fiscais do cliente para o documento (RN-03, RN-09). */
class CustomerSnapshot
{
    public function __construct(private readonly CustomerDirectory $customers) {}

    /** @return array{customer_id: int, customer_type: string, customer_nif: string|null, customer_name: string, customer_address: string|null} */
    public function for(int $customerId): array
    {
        $c = $this->customers->fiscalProfile($customerId) ?? throw new CannotIssue('Cliente não encontrado.');
        // RN-09: particular sem NIF sai como consumidor final `[validar limites]`; empresa sem NIF não se factura.
        if ($c['nif'] === null && $c['type'] === 'company') {
            throw new CannotIssue('O cliente empresa não tem NIF.');
        }

        return [
            'customer_id' => $c['id'], 'customer_type' => $c['type'], 'customer_nif' => $c['nif'],
            'customer_name' => $c['name'], 'customer_address' => $c['address'],
        ];
    }
}
