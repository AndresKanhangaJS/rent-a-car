<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\ReservationDiscountLimit;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * API pública para Rentals (spec Contratos §4, RN-04, RN-05, RN-12): o mesmo bloqueio e a mesma regra de
 * disponibilidade das reservas, para que contratos e reservas nunca ocupem a mesma viatura.
 *
 * Ordem de bloqueios: `lock()` (delegação, categoria) antes da linha do contrato, da reserva e da viatura.
 */
class RentalCapacity
{
    public function __construct(private readonly ReservationGuard $guard) {}

    /**
     * Pré-condição: `lock()` já chamado nesta transacção para a categoria do alvo.
     *
     * @param  array{branch_id: int, category_id: int, model_id?: int|null, vehicle_id?: int|null}  $target
     *
     * @throws ValidationException
     */
    public function handle(array $target, CarbonInterface $start, CarbonInterface $end, ?int $exceptReservationId = null, ?int $exceptContractId = null): void
    {
        $this->guard->assertAvailable($target, $start, $end, $exceptReservationId, $exceptContractId);
    }

    /** @param  list<int>  $categoryIds */
    public function lock(int $branchId, array $categoryIds): void
    {
        $this->guard->lock($branchId, $categoryIds);
    }

    /** Margem entre alugueres da delegação (Reservas RN-03). */
    public function bufferMinutes(int $branchId): int
    {
        return BranchReservationSettings::forBranch($branchId)->buffer_minutes;
    }

    /** Limite de desconto do papel (Reservas RN-14), usado nos ajustes do fecho (Contratos RN-12). */
    public function maxDiscountBp(User $user): int
    {
        return ReservationDiscountLimit::maxFor($user->role()?->value);
    }
}
