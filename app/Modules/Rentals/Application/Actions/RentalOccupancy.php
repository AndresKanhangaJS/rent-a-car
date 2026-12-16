<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Illuminate\Database\Eloquent\Builder;

/**
 * API pública (RF-14) para a disponibilidade em Reservations: viaturas ocupadas por contratos em curso.
 *
 * Um contrato em curso ocupa a viatura de [check-out, devolução prevista + margem). Fica ocupada sem data de fim
 * quando o contrato está atrasado (CA-15) ou termina noutra delegação (a viatura muda de delegação no check-in).
 */
class RentalOccupancy
{
    /** Fim «sem data» (31-12-9999). */
    public const int OPEN_END = 253402300799;

    /**
     * Contratos em curso de uma categoria na delegação de levantamento. Com `$locking` a leitura é bloqueante
     * (`sharedLock`), como a das reservas no ReservationGuard: vê sempre os dados confirmados mais recentes.
     *
     * @return list<array{contract_id: int, category_id: int, vehicle_id: int, model_id: int|null, start: int, end: int}>
     */
    public function handle(int $branchId, int $categoryId, ?int $exceptContractId = null, bool $locking = false): array
    {
        return $this->intervals(fn (Builder $q) => $q->where('branch_id', $branchId)->where('category_id', $categoryId), $exceptContractId, $locking);
    }

    /**
     * Contrato em curso de uma viatura (no máximo um).
     *
     * @return array{contract_id: int, category_id: int, vehicle_id: int, model_id: int|null, start: int, end: int}|null
     */
    public function forVehicle(int $vehicleId, ?int $exceptContractId = null, bool $locking = false): ?array
    {
        return $this->intervals(fn (Builder $q) => $q->where('vehicle_id', $vehicleId), $exceptContractId, $locking)[0] ?? null;
    }

    /**
     * Por categoria, para o mapa de disponibilidade.
     *
     * @param  list<int>  $categoryIds
     * @return array<int, list<array{contract_id: int, category_id: int, vehicle_id: int, model_id: int|null, start: int, end: int}>>
     */
    public function byCategory(int $branchId, array $categoryIds): array
    {
        $result = [];
        foreach ($this->intervals(fn (Builder $q) => $q->where('branch_id', $branchId)->whereIn('category_id', $categoryIds), null, false) as $row) {
            $result[$row['category_id']][] = $row;
        }

        return $result;
    }

    /**
     * @param  \Closure(Builder<RentalContract>): mixed  $filter
     * @return list<array{contract_id: int, category_id: int, vehicle_id: int, model_id: int|null, start: int, end: int}>
     */
    private function intervals(\Closure $filter, ?int $exceptContractId, bool $locking): array
    {
        $now = now()->getTimestamp();

        return array_values(RentalContract::query()->withoutGlobalScopes()->where('status', ContractStatus::Active)
            ->tap($filter)
            ->when($exceptContractId !== null, fn (Builder $q) => $q->whereKeyNot($exceptContractId))
            ->when($locking, fn (Builder $q) => $q->sharedLock())
            ->get(['id', 'branch_id', 'return_branch_id', 'category_id', 'model_id', 'vehicle_id', 'checked_out_at', 'expected_return_at', 'buffer_minutes'])
            ->map(function (RentalContract $c) use ($now) {
                $end = $c->expected_return_at->getTimestamp() + $c->buffer_minutes * 60;

                return [
                    'contract_id' => $c->id, 'category_id' => $c->category_id, 'vehicle_id' => (int) $c->vehicle_id, 'model_id' => $c->model_id,
                    'start' => (int) $c->checked_out_at?->getTimestamp(),
                    'end' => $c->isOneWay() || $end <= $now ? self::OPEN_END : $end,
                ];
            })->all());
    }
}
