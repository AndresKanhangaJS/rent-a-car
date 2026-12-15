<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Enums\StatusKind;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** RF-03 / D2: só estados de indisponibilidade são criados/editados; os de sistema são fixos. */
class SaveVehicleStatus
{
    /**
     * @param  array<string, mixed>  $data  validado (StatusRequest): name, colour, requires_reason, is_active
     */
    public function handle(array $data, ?VehicleStatus $status = null): VehicleStatus
    {
        return DB::transaction(function () use ($data, $status) {
            if ($status !== null && ! $status->isUnavailable()) {
                throw ValidationException::withMessages(['name' => 'Os estados de sistema não podem ser alterados.']);
            }

            if ($status !== null && ! $data['is_active'] && $status->is_active
                && Vehicle::query()->withoutGlobalScopes()->where('status_id', $status->id)->exists()) {
                throw ValidationException::withMessages(['is_active' => 'Existem viaturas neste estado; mude-as antes de o desactivar.']);
            }

            if ($status === null) {
                $status = new VehicleStatus([
                    'code' => $this->uniqueCode($data['name']),
                    'kind' => StatusKind::Unavailable,
                    'sort_order' => (int) VehicleStatus::query()->max('sort_order') + 1,
                ]);
            }

            $status->fill($data)->save();

            return $status;
        });
    }

    private function uniqueCode(string $name): string
    {
        $base = Str::limit(Str::slug($name, '_'), 30, '') ?: 'status';
        $code = $base;
        $i = 2;

        while (VehicleStatus::query()->where('code', $code)->exists()) {
            $code = $base.'_'.$i++;
        }

        return $code;
    }
}
