<?php

namespace App\Modules\Fleet\Application\Actions;

use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Fleet\Domain\Models\VehicleStatus;

/**
 * RF-13: contagem de viaturas por estado (respeita o isolamento por delegação do utilizador autenticado).
 * API pública do módulo usada pelo dashboard.
 */
class FleetSummary
{
    /**
     * @return array{total: int, by_status: list<array{code: string, name: string, colour: string, count: int}>}
     */
    public function handle(?int $branchId = null): array
    {
        $counts = Vehicle::query()
            ->when($branchId !== null, fn ($q) => $q->where('branch_id', $branchId))
            ->selectRaw('status_id, count(*) as aggregate')
            ->groupBy('status_id')
            ->pluck('aggregate', 'status_id');

        $statuses = VehicleStatus::query()->orderBy('sort_order')->get(['id', 'code', 'name', 'colour']);

        return [
            'total' => (int) $counts->sum(),
            'by_status' => array_values($statuses
                ->filter(fn (VehicleStatus $s) => $counts->has($s->id))
                ->map(fn (VehicleStatus $s) => ['code' => $s->code, 'name' => $s->name, 'colour' => $s->colour, 'count' => (int) $counts[$s->id]])
                ->all()),
        ];
    }
}
