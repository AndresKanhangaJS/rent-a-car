<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;

/**
 * API pública da Frota para o módulo Pricing (spec Preços RN-03): resolve e lista alvos de preço
 * sem expor modelos internos. Tipos: 'category' | 'model' | 'vehicle'.
 */
class PricingTargets
{
    /**
     * Rótulos dos alvos existentes (viaturas só da delegação indicada).
     *
     * @param  list<int>  $ids
     * @return array<int, string> id => rótulo
     */
    public function handle(string $type, array $ids, int $branchId): array
    {
        if ($ids === []) {
            return [];
        }

        return match ($type) {
            'category' => VehicleCategory::query()->whereIn('id', $ids)->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (VehicleCategory $c) => [$c->id => "{$c->code} - {$c->name}"])->all(),
            'model' => VehicleModel::query()->with('make:id,name')->whereIn('id', $ids)->get(['id', 'make_id', 'name'])
                ->mapWithKeys(fn (VehicleModel $m) => [$m->id => "{$m->make->name} {$m->name}"])->all(),
            'vehicle' => Vehicle::query()->withoutGlobalScopes()->where('branch_id', $branchId)->whereIn('id', $ids)->get(['id', 'plate'])
                ->mapWithKeys(fn (Vehicle $v) => [$v->id => $v->plate])->all(),
            default => [],
        };
    }

    /**
     * Opções activas para formulários.
     *
     * @return array{category: list<array{value: string, label: string}>, model: list<array{value: string, label: string}>, vehicle: list<array{value: string, label: string}>}
     */
    public function options(int $branchId): array
    {
        return array_map('array_values', [
            'category' => VehicleCategory::query()->where('is_active', true)->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (VehicleCategory $c) => ['value' => (string) $c->id, 'label' => "{$c->code} - {$c->name}"])->values()->all(),
            'model' => VehicleModel::query()->with('make:id,name')->where('is_active', true)->get(['id', 'make_id', 'name'])
                ->map(fn (VehicleModel $m) => ['value' => (string) $m->id, 'label' => "{$m->make->name} {$m->name}"])
                ->sortBy('label')->values()->all(),
            'vehicle' => Vehicle::query()->withoutGlobalScopes()->where('branch_id', $branchId)->orderBy('plate')->get(['id', 'plate'])
                ->map(fn (Vehicle $v) => ['value' => (string) $v->id, 'label' => $v->plate])->values()->all(),
        ]);
    }

    /**
     * Perfil de preço de uma viatura da delegação (para a cotação), ou null.
     *
     * @return array{id: int, branch_id: int, category_id: int, model_id: int}|null
     */
    public function vehicle(int $vehicleId, int $branchId): ?array
    {
        $v = Vehicle::query()->withoutGlobalScopes()->whereKey($vehicleId)->where('branch_id', $branchId)
            ->first(['id', 'branch_id', 'category_id', 'model_id']);

        return $v === null ? null : ['id' => $v->id, 'branch_id' => $v->branch_id, 'category_id' => $v->category_id, 'model_id' => $v->model_id];
    }

    /**
     * Mapas de resolução por texto para importação: código da categoria, «Marca Modelo» e matrícula (normalizados).
     *
     * @return array{category: array<string, int>, model: array<string, int>, vehicle: array<string, int>}
     */
    public function lookup(int $branchId): array
    {
        return [
            'category' => VehicleCategory::query()->pluck('id', 'code')
                ->mapWithKeys(fn ($id, $code) => [mb_strtoupper((string) $code) => (int) $id])->all(),
            'model' => VehicleModel::query()->with('make:id,name')->get(['id', 'make_id', 'name'])
                ->mapWithKeys(fn (VehicleModel $m) => [mb_strtoupper("{$m->make->name} {$m->name}") => $m->id])->all(),
            'vehicle' => Vehicle::query()->withoutGlobalScopes()->where('branch_id', $branchId)->pluck('id', 'plate_normalized')
                ->mapWithKeys(fn ($id, $plate) => [(string) $plate => (int) $id])->all(),
        ];
    }

    public static function normalizePlate(string $plate): string
    {
        return Vehicle::normalizePlate($plate);
    }
}
