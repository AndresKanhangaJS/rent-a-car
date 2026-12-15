<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\VehicleHistory;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Domain\StatusTransitions;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-07 / RN-04 / RN-08: mudança manual de estado, com lock na viatura. */
class ChangeVehicleStatus
{
    public function __construct(private readonly VehicleHistory $history) {}

    public function handle(Vehicle $vehicle, VehicleStatus $to, ?string $reason, User $by): Vehicle
    {
        return DB::transaction(function () use ($vehicle, $to, $reason, $by) {
            $locked = Vehicle::query()->with('status')->whereKey($vehicle->id)->lockForUpdate()->firstOrFail();

            if (! StatusTransitions::allowsManual($locked->status, $to)) {
                throw ValidationException::withMessages([
                    'status_id' => "Não é possível passar de «{$locked->status->name}» para «{$to->name}».",
                ]);
            }

            $reason = $reason !== null ? trim($reason) : null;

            if (StatusTransitions::requiresReason($to) && ($reason === null || $reason === '')) {
                throw ValidationException::withMessages(['reason' => 'Indique o motivo.']);
            }

            $this->history->changeStatus($locked, $to, $reason ?: null, $by);

            activity('fleet')->event('status-changed')->causedBy($by)->performedOn($locked)
                ->withProperties(['to' => $to->code, 'reason' => $reason])
                ->log("Estado alterado para {$to->name}");

            return $locked;
        });
    }
}
