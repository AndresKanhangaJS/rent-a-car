<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;

/**
 * API pública de Clientes para outros módulos (acordos corporativos em Pricing, reservas):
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
     * Dados para reservas (spec Reservas RN-01, RN-22): identificação, email de contacto e condutores activos.
     *
     * @return array{id: int, branch_id: int, name: string, type: string, status: string, email: string|null, drivers: list<array{value: string, label: string}>}|null
     */
    public function profile(int $id): ?array
    {
        $c = Customer::query()->withoutGlobalScopes()->with(['company', 'drivers' => fn ($q) => $q->where('is_active', true)->orderByDesc('is_primary')->orderBy('full_name')])
            ->find($id);
        if ($c === null) {
            return null;
        }

        return [
            ...self::row($c),
            'email' => $c->email ?? $c->company?->contact_email,
            'drivers' => array_values($c->drivers->map(fn (Driver $d) => ['value' => (string) $d->id, 'label' => $d->full_name])->all()),
        ];
    }

    /**
     * IDs de clientes das delegações indicadas cujo nome começa pelo termo (palavra) ou com esse NIF (máx. 200).
     *
     * @param  list<int>  $branchIds
     * @return list<int>
     */
    public function idsMatching(array $branchIds, string $term): array
    {
        $term = trim($term);
        if (mb_strlen($term) < 2 || $branchIds === []) {
            return [];
        }
        $like = addcslashes($term, '%_\\');
        $code = Customer::normalizeCode($term);

        return array_values(array_map('intval', Customer::query()->withoutGlobalScopes()->whereIn('branch_id', $branchIds)
            ->where(fn ($q) => $q->where('name', 'like', $like.'%')->orWhere('name', 'like', '% '.$like.'%')
                ->when($code !== null && strlen($code) >= 3, fn ($w) => $w->orWhere('nif_normalized', 'like', $code.'%')))
            ->orderBy('name')->limit(200)->pluck('id')->all()));
    }

    /**
     * Nomes para listagens.
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function driverNames(array $ids): array
    {
        return $ids === [] ? [] : Driver::query()->withoutGlobalScopes()->whereIn('id', $ids)->pluck('full_name', 'id')
            ->map(fn ($n) => (string) $n)->all();
    }

    /**
     * @return array{id: int, branch_id: int, name: string, type: string, status: string}
     */
    private static function row(Customer $c): array
    {
        return ['id' => $c->id, 'branch_id' => $c->branch_id, 'name' => $c->name, 'type' => $c->type->value, 'status' => $c->status->value];
    }
}
