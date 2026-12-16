<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Enums\TransferStatus;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleTransfer;
use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Reservations\Application\Actions\ReservationAvailability;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-09 / RN-06 / RN-07: pedido pela sede; só viaturas Disponível sem transferência activa. */
class RequestTransfer
{
    public function __construct(private readonly ReservationAvailability $reservations) {}

    public function handle(Vehicle $vehicle, Branch $to, ?Carbon $expectedOn, ?string $notes, User $by): VehicleTransfer
    {
        return DB::transaction(function () use ($vehicle, $to, $expectedOn, $notes, $by) {
            $locked = Vehicle::query()->with('status')->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            if (! $locked->status->isSystem(SystemStatus::Available)) {
                throw ValidationException::withMessages(['vehicle_id' => 'Só é possível transferir viaturas disponíveis.']);
            }

            // Spec Reservas R18: retirar primeiro a atribuição da viatura nas reservas activas.
            if ($this->reservations->vehicleHasActiveReservations($locked->id)) {
                throw ValidationException::withMessages(['vehicle_id' => 'A viatura está atribuída a uma reserva activa. Retire a atribuição antes de a transferir.']);
            }

            if ($to->id === $locked->branch_id || ! $to->is_active) {
                throw ValidationException::withMessages(['to_branch_id' => 'Escolha uma delegação activa diferente da actual.']);
            }

            $active = VehicleTransfer::query()->withoutGlobalScopes()
                ->where('vehicle_id', $locked->id)
                ->whereIn('status', [TransferStatus::Requested, TransferStatus::InTransit])
                ->exists();

            if ($active) {
                throw ValidationException::withMessages(['vehicle_id' => 'A viatura já tem uma transferência em curso.']);
            }

            try {
                $transfer = VehicleTransfer::query()->create([
                    'vehicle_id' => $locked->id,
                    'from_branch_id' => $locked->branch_id,
                    'to_branch_id' => $to->id,
                    'status' => TransferStatus::Requested,
                    'expected_on' => $expectedOn,
                    'notes' => $notes,
                    'requested_by' => $by->id,
                    'requested_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['vehicle_id' => 'A viatura já tem uma transferência em curso.']);
            }

            $this->audit($transfer, $by, 'transfer-requested', "Transferência pedida para {$to->name}");

            return $transfer;
        });
    }

    private function audit(VehicleTransfer $transfer, User $by, string $event, string $description): void
    {
        activity('fleet')->event($event)->causedBy($by)->performedOn($transfer)
            ->withProperties(['vehicle_id' => $transfer->vehicle_id, 'from' => $transfer->from_branch_id, 'to' => $transfer->to_branch_id])
            ->log($description);
    }
}
