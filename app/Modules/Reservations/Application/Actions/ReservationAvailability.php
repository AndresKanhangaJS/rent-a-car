<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Rentals\Application\Actions\RentalOccupancy;
use App\Modules\Reservations\Application\Occupancy;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * API pública de disponibilidade (RF-12, RF-16), para o mapa, a Frota (R18) e futuros Rentals e PublicPortal.
 * Leitura sem bloqueio: a garantia está na gravação (ReservationGuard).
 */
class ReservationAvailability
{
    public function __construct(
        private readonly ReservableFleet $fleet,
        private readonly RentalOccupancy $rentals,
    ) {}

    /** Viaturas livres de uma categoria (e modelo) em todo o período. */
    public function handle(int $branchId, int $categoryId, ?int $modelId, CarbonInterface $start, CarbonInterface $end): int
    {
        $rows = Reservation::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('category_id', $categoryId)
            ->active()->overlapping($start, $end)->get(['pickup_at', 'blocks_until', 'model_id', 'vehicle_id']);

        $contracts = $this->rentals->handle($branchId, $categoryId);

        if ($modelId !== null) {
            $ids = $this->fleet->vehicleIdsOfModel($branchId, $categoryId, $modelId);
            $rows = $rows->filter(fn (Reservation $r) => $r->model_id === $modelId || in_array($r->vehicle_id, $ids, true));
            $contracts = array_values(array_filter($contracts, fn (array $c) => in_array($c['vehicle_id'], $ids, true)));
        }

        $intervals = [
            ...$rows->map(fn (Reservation $r) => [$r->pickup_at->getTimestamp(), $r->blocks_until->getTimestamp()])->all(),
            ...array_map(fn (array $c) => [$c['start'], $c['end']], $contracts),
        ];
        $peak = Occupancy::peak($intervals, $start->getTimestamp(), $end->getTimestamp());

        return max(0, $this->fleet->handle($branchId, $categoryId, $modelId) + count($contracts) - $peak);
    }

    /** R18: a viatura tem reserva activa atribuída que ainda não terminou. */
    public function vehicleHasActiveReservations(int $vehicleId): bool
    {
        return Reservation::query()->withoutGlobalScopes()->where('vehicle_id', $vehicleId)->active()
            ->where('blocks_until', '>', now())->exists();
    }

    /**
     * Mapa por categoria e dia (calendário de Luanda): frota disponível, ocupação máxima e livres.
     *
     * @param  list<int>  $categoryIds
     * @return array<int, list<array{date: string, fleet: int, booked: int, free: int}>>
     */
    public function map(int $branchId, array $categoryIds, CarbonImmutable $from, int $days): array
    {
        $capacity = $this->fleet->capacityByCategory($branchId);
        $start = $from->setTimezone('Africa/Luanda')->startOfDay();
        $end = $start->addDays($days);

        $rows = Reservation::query()->withoutGlobalScopes()->where('branch_id', $branchId)->whereIn('category_id', $categoryIds)
            ->active()->overlapping($start, $end)
            ->get(['category_id', 'pickup_at', 'blocks_until'])->groupBy('category_id');

        $contracts = $this->rentals->byCategory($branchId, $categoryIds);

        $result = [];
        foreach ($categoryIds as $categoryId) {
            $intervals = [
                ...($rows->get($categoryId) ?? collect())->map(fn (Reservation $r) => [$r->pickup_at->getTimestamp(), $r->blocks_until->getTimestamp()])->all(),
                ...array_map(fn (array $c) => [$c['start'], $c['end']], $contracts[$categoryId] ?? []),
            ];
            $fleet = ($capacity[$categoryId] ?? 0) + count($contracts[$categoryId] ?? []);
            for ($i = 0; $i < $days; $i++) {
                $day = $start->addDays($i);
                $booked = Occupancy::peak($intervals, $day->getTimestamp(), $day->addDay()->getTimestamp());
                $result[$categoryId][] = ['date' => $day->toDateString(), 'fleet' => $fleet, 'booked' => $booked, 'free' => max(0, $fleet - $booked)];
            }
        }

        return $result;
    }
}
