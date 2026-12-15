<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Models\Customer;

/**
 * API pública de Clientes para outros módulos (ex.: acordos corporativos em Pricing):
 * devolve só dados de identificação, sem modelos internos.
 */
class CustomerDirectory
{
    /**
     * @param  list<int>  $ids
     * @return array<int, array{id: int, branch_id: int, name: string, type: string, status: string}>
     */
    public function handle(array $ids): array
    {
        if ($ids === []) {
            return [];
        }

        return Customer::query()->withoutGlobalScopes()->whereIn('id', $ids)->get(['id', 'branch_id', 'name', 'type', 'status'])
            ->mapWithKeys(fn (Customer $c) => [$c->id => self::row($c)])->all();
    }

    /**
     * Empresas activas da delegação cujo nome ou NIF começa pelo termo (máx. 10).
     *
     * @return list<array{id: int, branch_id: int, name: string, type: string, status: string}>
     */
    public function searchCompanies(int $branchId, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2) {
            return [];
        }

        $like = addcslashes($term, '%_\\');
        $code = Customer::normalizeCode($term);

        return array_values(Customer::query()->withoutGlobalScopes()
            ->where('branch_id', $branchId)->where('type', CustomerType::Company)->where('status', 'active')
            ->where(fn ($q) => $q->where('name', 'like', $like.'%')->orWhere('name', 'like', '% '.$like.'%')
                ->when($code !== null, fn ($w) => $w->orWhere('nif_normalized', 'like', $code.'%')))
            ->orderBy('name')->limit(10)->get(['id', 'branch_id', 'name', 'type', 'status'])
            ->map(fn (Customer $c) => self::row($c))->all());
    }

    /**
     * @return array{id: int, branch_id: int, name: string, type: string, status: string}
     */
    private static function row(Customer $c): array
    {
        return ['id' => $c->id, 'branch_id' => $c->branch_id, 'name' => $c->name, 'type' => $c->type->value, 'status' => $c->status->value];
    }
}
