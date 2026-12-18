<?php

namespace App\Modules\Payments\Application\Actions;

use App\Modules\Payments\Domain\Models\PaymentAccount;

/**
 * RF-12 / Y10 / CA-09: totais em dívida e em crédito de um cliente, em todas as delegações, por moeda. Só totais, sem
 * documentos (o detalhe de outras delegações não é visível). Conta só documentos terminados (contrato fechado, reserva
 * terminada). Só leitura; a autorização é de quem chama.
 */
class CustomerBalance
{
    /**
     * @return list<array{currency: string, debt: int, credit: int}>
     */
    public function handle(int $customerId): array
    {
        return array_values(PaymentAccount::query()->withoutGlobalScopes()->where('customer_id', $customerId)->where('final', true)
            ->where('balance', '<>', 0)->selectRaw('currency, sum(greatest(balance, 0)) as debt, sum(greatest(-balance, 0)) as credit')
            ->groupBy('currency')->orderBy('currency')->toBase()->get()
            ->map(fn ($r) => ['currency' => (string) $r->currency, 'debt' => (int) $r->debt, 'credit' => (int) $r->credit])->all());
    }
}
