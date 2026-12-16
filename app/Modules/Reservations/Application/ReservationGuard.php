<?php

namespace App\Modules\Reservations\Application;

use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Rentals\Application\Actions\RentalOccupancy;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonInterface;
use Closure;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Disponibilidade com bloqueio pessimista (ADR 003, RN-03 a RN-06).
 *
 * Ordem de bloqueios (sempre a mesma, sem ciclos): linhas (delegação, categoria) por ordem crescente,
 * depois a linha da reserva, depois a viatura (Frota) e no fim a sequência de numeração.
 * A leitura de ocupação dentro da gravação é bloqueante (`sharedLock`), por isso vê sempre os dados
 * confirmados mais recentes, mesmo que a Action corra dentro de outra transacção (REPEATABLE READ).
 */
class ReservationGuard
{
    /** Espera máxima por um bloqueio nestas transacções (o valor por defeito do MySQL é 50 s). */
    private const int LOCK_WAIT_SECONDS = 10;

    public function __construct(
        private readonly ReservableFleet $fleet,
        private readonly RentalOccupancy $rentals,
    ) {}

    /**
     * Bloqueia as linhas (delegação, categoria), por ordem, para evitar deadlocks.
     *
     * @param  list<int>  $categoryIds
     */
    public function lock(int $branchId, array $categoryIds): void
    {
        $categoryIds = array_values(array_unique($categoryIds));
        sort($categoryIds);

        if (DB::getDriverName() === 'mysql' && DB::transactionLevel() > 0) {
            // Só nesta transacção: no fim (commit ou rollback) a sessão volta ao valor global, para não afectar
            // transacções seguintes na mesma ligação (workers com ligação persistente).
            DB::statement('set session innodb_lock_wait_timeout = '.self::LOCK_WAIT_SECONDS);
            $restore = fn () => DB::statement('set session innodb_lock_wait_timeout = default');
            DB::afterCommit($restore);
            DB::afterRollBack($restore);
        }

        foreach ($categoryIds as $categoryId) {
            DB::statement(
                'insert into reservation_locks (branch_id, category_id) values (?, ?) on duplicate key update branch_id = branch_id',
                [$branchId, $categoryId],
            );
        }

        DB::table('reservation_locks')->where('branch_id', $branchId)->whereIn('category_id', $categoryIds)
            ->orderBy('category_id')->lockForUpdate()->get();
    }

    /**
     * Corre `$work` numa transacção com a categoria actual da reserva bloqueada e a linha da reserva bloqueada.
     * Se outra gravação mudou a categoria entretanto, volta a tentar com a categoria nova.
     *
     * @template T
     *
     * @param  Closure(Reservation): T  $work
     * @return T
     */
    public function withReservation(Reservation $reservation, Closure $work): mixed
    {
        for ($attempt = 1; ; $attempt++) {
            $categoryId = (int) Reservation::query()->withoutGlobalScopes()->whereKey($reservation->id)->value('category_id');

            $result = DB::transaction(function () use ($reservation, $categoryId, $work) {
                $this->lock($reservation->branch_id, [$categoryId]);
                $locked = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);

                return $locked->category_id === $categoryId ? [true, $work($locked)] : [false, null];
            }, 3);

            if ($result[0]) {
                return $result[1];
            }
            if ($attempt >= 3) {
                ReservationRules::fail('reservation', 'A reserva está a ser alterada por outro utilizador. Tente novamente.');
            }
        }
    }

    /**
     * Pré-condição: `lock()` já foi chamado nesta transacção para a categoria do alvo.
     *
     * @param  array{branch_id: int, category_id: int, model_id?: int|null, vehicle_id?: int|null}  $target
     *
     * @throws ValidationException
     */
    public function assertAvailable(array $target, CarbonInterface $start, CarbonInterface $end, ?int $exceptId = null, ?int $exceptContractId = null): void
    {
        $message = $this->problem($target, $start, $end, $exceptId, true, $exceptContractId);
        if ($message !== null) {
            throw ValidationException::withMessages([$message[0] => $message[1]]);
        }
    }

    /**
     * Motivo da indisponibilidade ou null se houver lugar. Sem `$locking` serve para pré-visualizar.
     *
     * Capacidade = viaturas «Disponível» + viaturas dos contratos em curso (spec Contratos §4); ocupação = reservas
     * activas + contratos em curso (`RentalOccupancy`). `$exceptId` e `$exceptContractId` excluem a própria reserva ou contrato.
     *
     * @param  array{branch_id: int, category_id: int, model_id?: int|null, vehicle_id?: int|null}  $target
     * @return array{0: string, 1: string}|null [campo, mensagem]
     */
    public function problem(array $target, CarbonInterface $start, CarbonInterface $end, ?int $exceptId = null, bool $locking = false, ?int $exceptContractId = null): ?array
    {
        $branchId = $target['branch_id'];
        $categoryId = $target['category_id'];
        $modelId = $target['model_id'] ?? null;
        $vehicleId = $target['vehicle_id'] ?? null;

        $rows = Reservation::query()->withoutGlobalScopes()
            ->where('branch_id', $branchId)->where('category_id', $categoryId)
            ->active()->overlapping($start, $end)
            ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
            ->when($locking, fn ($q) => $q->sharedLock())
            ->get(['id', 'pickup_at', 'blocks_until', 'model_id', 'vehicle_id']);
        // A viatura do contrato excluído continua a contar como capacidade; só a sua ocupação é ignorada.
        $allContracts = $this->rentals->handle($branchId, $categoryId, null, $locking);
        $contracts = array_values(array_filter($allContracts, fn (array $c) => $c['contract_id'] !== $exceptContractId));

        $window = [$start->getTimestamp(), $end->getTimestamp()];

        if ($vehicleId !== null) {
            $vehicle = $this->fleet->vehicle($vehicleId, $branchId, $locking);
            if ($vehicle === null || $vehicle['category_id'] !== $categoryId || ($modelId !== null && $vehicle['model_id'] !== $modelId)) {
                return ['vehicle_id', 'A viatura não pertence à categoria ou ao modelo escolhido nesta delegação.'];
            }
            // Também noutras categorias (viatura que mudou de categoria na Frota).
            $taken = $rows->contains('vehicle_id', $vehicleId) || Reservation::query()->withoutGlobalScopes()
                ->where('vehicle_id', $vehicleId)->active()->overlapping($start, $end)
                ->when($exceptId !== null, fn ($q) => $q->whereKeyNot($exceptId))
                ->when($locking, fn ($q) => $q->sharedLock())->exists();
            // Alugada: livre só fora do período do contrato em curso.
            $contract = $this->rentals->forVehicle($vehicleId, $exceptContractId, $locking);
            $usable = $vehicle['available'] || ($vehicle['rented'] && ($contract !== null || $exceptContractId !== null));
            $busy = $contract !== null && $contract['start'] < $window[1] && $contract['end'] > $window[0];
            if (! $usable || $taken || $busy) {
                return ['vehicle_id', 'A viatura escolhida não está livre neste período.'];
            }
        }

        $intervals = fn ($subset, array $contractSubset) => [
            ...$subset->map(fn (Reservation $r) => [$r->pickup_at->getTimestamp(), $r->blocks_until->getTimestamp()])->all(),
            ...array_map(fn (array $c) => [$c['start'], $c['end']], $contractSubset),
        ];

        $capacity = $this->fleet->handle($branchId, $categoryId) + count($allContracts);
        if (Occupancy::peak($intervals($rows, $contracts), ...$window) + 1 > $capacity) {
            return ['category_id', 'Não há viaturas disponíveis desta categoria para o período escolhido.'];
        }

        if ($modelId !== null) {
            $modelVehicles = $this->fleet->vehicleIdsOfModel($branchId, $categoryId, $modelId);
            $subset = $rows->filter(fn (Reservation $r) => $r->model_id === $modelId || in_array($r->vehicle_id, $modelVehicles, true));
            $ofModel = fn (array $c) => in_array($c['vehicle_id'], $modelVehicles, true);
            $modelContracts = array_values(array_filter($contracts, $ofModel));
            if (Occupancy::peak($intervals($subset, $modelContracts), ...$window) + 1 > $this->fleet->handle($branchId, $categoryId, $modelId) + count(array_filter($allContracts, $ofModel))) {
                return ['model_id', 'Não há viaturas disponíveis deste modelo para o período escolhido.'];
            }
        }

        return null;
    }
}
