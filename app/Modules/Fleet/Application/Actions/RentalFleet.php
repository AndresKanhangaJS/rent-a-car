<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleHistory;
use App\Modules\Fleet\Domain\Enums\StatusKind;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Fleet\Domain\StatusTransitions;
use Illuminate\Validation\ValidationException;

/**
 * API pública da Frota para o módulo Rentals (spec Contratos RN-04, RN-07, RN-13; Frota RN-08).
 * «Alugada» só se define e retira por aqui. Chamar dentro da transacção de quem chama (a viatura fica bloqueada).
 */
class RentalFleet
{
    /**
     * Dados da viatura para o contrato.
     *
     * @return array{id: int, branch_id: int, category_id: int, model_id: int, plate: string, label: string, odometer_km: int, status: string, status_name: string, available: bool}|null
     */
    public function handle(int $vehicleId): ?array
    {
        $v = Vehicle::query()->withoutGlobalScopes()->with(['status', 'model:id,make_id,name', 'model.make:id,name'])->find($vehicleId);

        return $v === null ? null : $this->describe($v);
    }

    /**
     * Viaturas que podem sair agora numa delegação («Disponível», sem transferência).
     *
     * @return list<array{value: string, label: string, category_id: string, model_id: string, odometer_km: int}>
     */
    public function rentable(int $branchId): array
    {
        return array_values(Vehicle::query()->withoutGlobalScopes()->with(['model:id,make_id,name', 'model.make:id,name'])
            ->where('branch_id', $branchId)->where('status_id', VehicleStatus::system(SystemStatus::Available)->id)
            ->whereNotExists(fn ($q) => $q->from('vehicle_transfers')->whereColumn('vehicle_transfers.vehicle_id', 'vehicles.id')
                ->whereIn('status', [TransferStatus::Requested->value, TransferStatus::InTransit->value]))
            ->orderBy('plate')->get()
            ->map(fn (Vehicle $v) => [
                'value' => (string) $v->id, 'label' => "{$v->plate} ({$v->model->make->name} {$v->model->name})",
                'category_id' => (string) $v->category_id, 'model_id' => (string) $v->model_id, 'odometer_km' => $v->odometer_km,
            ])->all());
    }

    /**
     * Estados possíveis depois de uma devolução (C12): «Disponível» e os estados de indisponibilidade activos.
     *
     * @return list<array{value: string, label: string, requires_reason: bool, code: string}>
     */
    public function returnStatuses(): array
    {
        return array_values(VehicleStatus::query()->where('is_active', true)
            ->where(fn ($q) => $q->where('code', SystemStatus::Available->value)->orWhere('kind', StatusKind::Unavailable->value))
            ->orderBy('sort_order')->get()
            ->map(fn (VehicleStatus $s) => ['value' => (string) $s->id, 'label' => $s->name, 'requires_reason' => $s->requires_reason, 'code' => $s->code])->all());
    }

    /**
     * IDs das viaturas cuja matrícula começa pelo termo (pesquisa de contratos).
     *
     * @return list<int>
     */
    public function idsMatchingPlate(string $term): array
    {
        $normalized = Vehicle::normalizePlate($term);
        if (mb_strlen($normalized) < 2) {
            return [];
        }

        return array_values(array_map('intval', Vehicle::query()->withoutGlobalScopes()
            ->where('plate_normalized', 'like', addcslashes($normalized, '%_\\').'%')->limit(200)->pluck('id')->all()));
    }

    /**
     * Rótulos «matrícula (marca modelo)».
     *
     * @param  list<int>  $ids
     * @return array<int, string>
     */
    public function labels(array $ids): array
    {
        return $ids === [] ? [] : Vehicle::query()->withoutGlobalScopes()->with(['model:id,make_id,name', 'model.make:id,name'])
            ->whereIn('id', $ids)->get()->mapWithKeys(fn (Vehicle $v) => [$v->id => "{$v->plate} ({$v->model->make->name} {$v->model->name})"])->all();
    }

    public function statusIdByCode(string $code): ?int
    {
        $id = VehicleStatus::query()->where('code', $code)->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Check-out (RN-04, RN-13): viatura «Disponível» da delegação e sem transferência passa a «Alugada»; km registado.
     *
     * @return array{id: int, branch_id: int, category_id: int, model_id: int, plate: string, label: string, odometer_km: int, status: string, status_name: string, available: bool}
     */
    public function checkOut(int $vehicleId, int $branchId, int $km, User $by, string $field = 'out_km'): array
    {
        $vehicle = $this->lock($vehicleId);
        $info = $this->describe($vehicle);
        if ($vehicle->branch_id !== $branchId || ! $info['available']) {
            throw ValidationException::withMessages(['vehicle_id' => 'A viatura escolhida não está livre para este período.']);
        }

        app(VehicleHistory::class)->recordOdometer($vehicle, $km, 'rental', $by, $field);
        app(VehicleHistory::class)->changeStatus($vehicle, VehicleStatus::system(SystemStatus::Rented), null, $by);

        return $this->describe($vehicle);
    }

    /**
     * Check-in (RN-13, C12): km registado; passa para a delegação de devolução e para o estado escolhido.
     */
    public function checkIn(int $vehicleId, int $km, int $returnBranchId, int $statusId, ?string $reason, User $by, string $field = 'in_km'): void
    {
        $vehicle = $this->lock($vehicleId);
        if (! $vehicle->status->isSystem(SystemStatus::Rented)) {
            throw ValidationException::withMessages([$field => 'A viatura não está registada como alugada.']);
        }

        $to = VehicleStatus::query()->whereKey($statusId)->where('is_active', true)->first();
        if ($to === null || ! ($to->isSystem(SystemStatus::Available) || $to->isUnavailable())) {
            throw ValidationException::withMessages(['vehicle_status_id' => 'Estado inválido para uma viatura devolvida.']);
        }
        $reason = $reason !== null && trim($reason) !== '' ? trim($reason) : null;
        if (StatusTransitions::requiresReason($to) && $reason === null) {
            throw ValidationException::withMessages(['status_reason' => 'Indique o motivo do estado da viatura.']);
        }

        app(VehicleHistory::class)->recordOdometer($vehicle, $km, 'rental', $by, $field);

        if ($vehicle->branch_id !== $returnBranchId) {
            $from = $vehicle->branch_id;
            $vehicle->forceFill(['branch_id' => $returnBranchId])->save();
            activity('fleet')->event('branch-changed')->causedBy($by)->performedOn($vehicle)
                ->withProperties(['from' => $from, 'to' => $returnBranchId, 'source' => 'rental'])
                ->log('Viatura devolvida noutra delegação');
        }

        app(VehicleHistory::class)->changeStatus($vehicle, $to, $reason, $by);
    }

    private function lock(int $vehicleId): Vehicle
    {
        return Vehicle::query()->withoutGlobalScopes()->with(['status', 'model:id,make_id,name', 'model.make:id,name'])
            ->whereKey($vehicleId)->lockForUpdate()->first()
            ?? throw ValidationException::withMessages(['vehicle_id' => 'Viatura inexistente.']);
    }

    /**
     * @return array{id: int, branch_id: int, category_id: int, model_id: int, plate: string, label: string, odometer_km: int, status: string, status_name: string, available: bool}
     */
    private function describe(Vehicle $v): array
    {
        $inTransfer = VehicleTransfer::query()->withoutGlobalScopes()->where('vehicle_id', $v->id)
            ->whereIn('status', [TransferStatus::Requested, TransferStatus::InTransit])->exists();

        return [
            'id' => $v->id, 'branch_id' => $v->branch_id, 'category_id' => $v->category_id, 'model_id' => $v->model_id,
            'plate' => $v->plate, 'label' => "{$v->plate} ({$v->model->make->name} {$v->model->name})", 'odometer_km' => $v->odometer_km,
            'status' => $v->status->code, 'status_name' => $v->status->name,
            'available' => $v->status->isSystem(SystemStatus::Available) && ! $inTransfer,
        ];
    }
}
