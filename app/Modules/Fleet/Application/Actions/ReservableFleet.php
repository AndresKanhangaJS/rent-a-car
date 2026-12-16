<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use Illuminate\Database\Eloquent\Builder;

/**
 * API pública da Frota para o módulo Reservations (spec Reservas RN-02, RN-04, RN-06), sem expor modelos internos.
 *
 * Frota disponível = viaturas da delegação em estado «Disponível». «Abatida» e «Em transferência» ficam de fora;
 * os estados de indisponibilidade contam como ocupados sem data de fim (R16). As viaturas «Alugada» entram pela
 * ocupação dos contratos (Rentals: `RentalOccupancy`), com a data prevista de devolução.
 */
class ReservableFleet
{
    private ?int $availableStatusId = null;

    /** Número de viaturas disponíveis de uma categoria (e modelo) na delegação. */
    public function handle(int $branchId, int $categoryId, ?int $modelId = null): int
    {
        return $this->available($branchId)->where('category_id', $categoryId)
            ->when($modelId !== null, fn (Builder $q) => $q->where('model_id', $modelId))
            ->count();
    }

    /**
     * Viaturas disponíveis por categoria na delegação.
     *
     * @return array<int, int> category_id => quantidade
     */
    public function capacityByCategory(int $branchId): array
    {
        return $this->available($branchId)->selectRaw('category_id, count(*) as total')->groupBy('category_id')
            ->pluck('total', 'category_id')->map(fn ($n) => (int) $n)->all();
    }

    /**
     * IDs das viaturas (qualquer estado) de um modelo numa categoria da delegação.
     *
     * @return list<int>
     */
    public function vehicleIdsOfModel(int $branchId, int $categoryId, int $modelId): array
    {
        return array_values(array_map('intval', Vehicle::query()->withoutGlobalScopes()->where('branch_id', $branchId)
            ->where('category_id', $categoryId)->where('model_id', $modelId)->pluck('id')->all()));
    }

    /**
     * Viatura da delegação. Disponível = estado «Disponível» e sem transferência pedida ou em curso (R18).
     * Com `$forUpdate`, bloqueia a linha da viatura até ao fim da transacção de quem chama (atribuição em Reservas).
     *
     * `rented`: «Alugada» (a disponibilidade depende do contrato, em Rentals).
     *
     * @return array{id: int, branch_id: int, category_id: int, model_id: int, plate: string, available: bool, rented: bool}|null
     */
    public function vehicle(int $vehicleId, int $branchId, bool $forUpdate = false): ?array
    {
        $v = Vehicle::query()->withoutGlobalScopes()->whereKey($vehicleId)->where('branch_id', $branchId)
            ->when($forUpdate, fn (Builder $q) => $q->lockForUpdate())
            ->first(['id', 'branch_id', 'category_id', 'model_id', 'plate', 'status_id']);
        if ($v === null) {
            return null;
        }

        $inTransfer = VehicleTransfer::query()->withoutGlobalScopes()->where('vehicle_id', $v->id)
            ->whereIn('status', [TransferStatus::Requested, TransferStatus::InTransit])->exists();

        return [
            'id' => $v->id, 'branch_id' => $v->branch_id, 'category_id' => $v->category_id, 'model_id' => $v->model_id,
            'plate' => $v->plate, 'available' => $v->status_id === $this->availableStatusId() && ! $inTransfer,
            'rented' => $v->status_id === VehicleStatus::system(SystemStatus::Rented)->id,
        ];
    }

    public function categoryIsActive(int $categoryId): bool
    {
        return VehicleCategory::query()->whereKey($categoryId)->where('is_active', true)->exists();
    }

    public function modelIsActive(int $modelId): bool
    {
        return VehicleModel::query()->whereKey($modelId)->where('is_active', true)->exists();
    }

    /**
     * Opções para o formulário de reserva: categorias activas, modelos com viaturas na delegação e viaturas disponíveis.
     *
     * @return array{categories: list<array{value: string, label: string}>, models: list<array{value: string, label: string, category_id: string}>, vehicles: list<array{value: string, label: string, category_id: string, model_id: string}>}
     */
    public function options(int $branchId): array
    {
        $vehicles = Vehicle::query()->withoutGlobalScopes()->with(['model:id,make_id,name', 'model.make:id,name'])
            ->where('branch_id', $branchId)->where('status_id', '!=', $this->retiredStatusId())
            ->orderBy('plate')->get(['id', 'category_id', 'model_id', 'plate', 'status_id']);

        $models = [];
        foreach ($vehicles as $v) {
            $key = $v->category_id.'-'.$v->model_id;
            $models[$key] ??= ['value' => (string) $v->model_id, 'label' => "{$v->model->make->name} {$v->model->name}", 'category_id' => (string) $v->category_id];
        }
        usort($models, fn (array $a, array $b) => strcmp($a['label'], $b['label']));

        $available = $this->availableStatusId();
        $rented = VehicleStatus::system(SystemStatus::Rented)->id;

        return [
            'categories' => array_values(VehicleCategory::query()->active()->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn (VehicleCategory $c) => ['value' => (string) $c->id, 'label' => "{$c->code} - {$c->name}"])->all()),
            'models' => $models,
            'vehicles' => array_values($vehicles->filter(fn (Vehicle $v) => in_array($v->status_id, [$available, $rented], true))
                ->map(fn (Vehicle $v) => [
                    'value' => (string) $v->id, 'label' => "{$v->plate} ({$v->model->make->name} {$v->model->name})".($v->status_id === $rented ? ' - alugada' : ''),
                    'category_id' => (string) $v->category_id, 'model_id' => (string) $v->model_id,
                ])->all()),
        ];
    }

    /**
     * Rótulos para listagens.
     *
     * @param  list<int>  $categoryIds
     * @param  list<int>  $modelIds
     * @param  list<int>  $vehicleIds
     * @return array{categories: array<int, string>, models: array<int, string>, vehicles: array<int, string>}
     */
    public function labels(array $categoryIds, array $modelIds, array $vehicleIds): array
    {
        return [
            'categories' => $categoryIds === [] ? [] : VehicleCategory::query()->whereIn('id', $categoryIds)->get(['id', 'code', 'name'])
                ->mapWithKeys(fn (VehicleCategory $c) => [$c->id => "{$c->code} - {$c->name}"])->all(),
            'models' => $modelIds === [] ? [] : VehicleModel::query()->with('make:id,name')->whereIn('id', $modelIds)->get(['id', 'make_id', 'name'])
                ->mapWithKeys(fn (VehicleModel $m) => [$m->id => "{$m->make->name} {$m->name}"])->all(),
            'vehicles' => $vehicleIds === [] ? [] : Vehicle::query()->withoutGlobalScopes()->whereIn('id', $vehicleIds)->pluck('plate', 'id')
                ->map(fn ($p) => (string) $p)->all(),
        ];
    }

    /**
     * @return Builder<Vehicle>
     */
    private function available(int $branchId): Builder
    {
        return Vehicle::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('status_id', $this->availableStatusId());
    }

    private function availableStatusId(): int
    {
        return $this->availableStatusId ??= VehicleStatus::system(SystemStatus::Available)->id;
    }

    private function retiredStatusId(): int
    {
        return VehicleStatus::system(SystemStatus::Retired)->id;
    }
}
