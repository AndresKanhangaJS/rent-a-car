<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;

/** RF-14: dados de contratos para outros módulos (Billing, Customers, Reporting). Só leitura; a autorização é de quem chama. */
class RentalRecords
{
    /**
     * Totais de um contrato fechado da delegação indicada.
     *
     * @return array{id: int, number: string, branch_id: int, customer_id: int, currency: string, lines: list<array<string, mixed>>, subtotal: int, tax_total: int, total: int, closed_at: string}|null
     */
    public function handle(int $contractId, int $branchId): ?array
    {
        $c = RentalContract::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('status', ContractStatus::Closed)->find($contractId);

        return $c === null ? null : [
            'id' => $c->id, 'number' => $c->number, 'branch_id' => $c->branch_id, 'customer_id' => $c->customer_id,
            'currency' => (string) $c->currency, 'lines' => array_values((array) ($c->settlement['lines'] ?? [])),
            'subtotal' => (int) $c->subtotal, 'tax_total' => (int) $c->tax_total, 'total' => (int) $c->total,
            'closed_at' => (string) $c->closed_at?->toIso8601String(),
        ];
    }

    /**
     * Contratos de um cliente, mais recentes primeiro.
     *
     * @return list<array{id: int, number: string, status: string, checked_out_at: string|null, total: int|null, currency: string|null}>
     */
    public function forCustomer(int $customerId, int $limit = 20): array
    {
        return array_values(RentalContract::query()->withoutGlobalScopes()->where('customer_id', $customerId)
            ->orderByDesc('created_at')->limit($limit)->get(['id', 'number', 'status', 'checked_out_at', 'total', 'currency'])
            ->map(fn (RentalContract $c) => [
                'id' => $c->id, 'number' => $c->number, 'status' => $c->status->value,
                'checked_out_at' => $c->checked_out_at?->toIso8601String(), 'total' => $c->total, 'currency' => $c->currency,
            ])->all());
    }
}
