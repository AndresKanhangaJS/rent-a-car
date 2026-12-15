<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\CustomerBlock;
use Illuminate\Database\Eloquent\Builder;

/**
 * RN-13 / D7a: a mesma pessoa (NIF ou documento) bloqueada noutra delegação → aviso, sem impedir.
 * Devolve só o motivo — nenhum outro dado pessoal da outra delegação.
 */
class BlockedElsewhere
{
    /**
     * @return list<string> motivos
     */
    public function handle(Customer $customer): array
    {
        $customer->loadMissing('individual');

        return $this->forIdentity(
            $customer->branch_id,
            $customer->nif_normalized,
            $customer->individual?->id_document_type->value,
            $customer->individual?->id_document_country,
            $customer->individual?->id_document_number_normalized,
        );
    }

    /**
     * @return list<string>
     */
    public function forIdentity(int $branchId, ?string $nif, ?string $docType, ?string $docCountry, ?string $docNumber): array
    {
        if ($nif === null && $docNumber === null) {
            return [];
        }

        $ids = Customer::query()->withoutGlobalScopes()
            ->where('branch_id', '!=', $branchId)
            ->where('status', CustomerStatus::Blocked)
            ->where(fn (Builder $q) => $q
                ->when($nif !== null, fn (Builder $w) => $w->orWhere('nif_normalized', $nif))
                ->when($docNumber !== null, fn (Builder $w) => $w->orWhereHas('individual', fn (Builder $i) => $i
                    ->where('id_document_type', $docType)->where('id_document_country', $docCountry)
                    ->where('id_document_number_normalized', $docNumber))))
            ->limit(10)
            ->pluck('id');

        if ($ids->isEmpty()) {
            return [];
        }

        return array_values(CustomerBlock::query()->with('reason:id,name')
            ->whereIn('customer_id', $ids)->where('action', 'block')
            ->latest('id')->get()->unique('customer_id')
            ->map(fn (CustomerBlock $b) => $b->reason->name)->all());
    }
}
