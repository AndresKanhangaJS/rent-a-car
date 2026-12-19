<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Rentals\Application\RentalNumber;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use App\Modules\Reservations\Application\Actions\ReservationForRental;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RF-01 / RF-02: abre um contrato (estado «aberto») a partir de uma reserva confirmada ou sem reserva (walk-in).
 * Ainda não ocupa a viatura: a disponibilidade garante-se no check-out, com bloqueio.
 */
class OpenRental
{
    public function __construct(
        private readonly ReservationForRental $reservations,
        private readonly RentalFleet $fleet,
        private readonly RentalRules $rules,
        private readonly RentalCapacity $capacity,
        private readonly RentalNumber $numbers,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validado (RentalRequest): branch_id e reservation_id, ou dados do walk-in
     * @return array{0: RentalContract, 1: list<string>}
     */
    public function handle(array $data, User $by): array
    {
        $branchId = (int) $data['branch_id'];
        $reservationId = isset($data['reservation_id']) ? (int) $data['reservation_id'] : null;

        return DB::transaction(function () use ($data, $by, $branchId, $reservationId) {
            if ($reservationId !== null) {
                [$attributes, $warnings] = $this->fromReservation($reservationId, $branchId);
            } else {
                [$attributes, $warnings] = $this->walkIn($data, $branchId);
            }

            $contract = RentalContract::query()->create([
                ...$attributes,
                'branch_id' => $branchId,
                'status' => ContractStatus::Open,
                'buffer_minutes' => $this->capacity->bufferMinutes($branchId),
                'notes' => $data['notes'] ?? null,
                'created_by' => $by->id,
                'number' => $this->numbers->next($branchId),
            ]);

            return [$contract, $warnings];
        }, 3);
    }

    /**
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function fromReservation(int $reservationId, int $branchId): array
    {
        // Bloqueia a reserva: dois pedidos simultâneos não abrem dois contratos (o índice único é a última defesa).
        $r = $this->reservations->handle($reservationId, $branchId, lock: true)
            ?? RentalRules::fail('reservation', 'Esta reserva não pode dar origem a um contrato.');

        $open = RentalContract::query()->withoutGlobalScopes()->where('reservation_id', $reservationId)
            ->whereIn('status', [ContractStatus::Open, ContractStatus::Active])->value('number');
        if ($open !== null) {
            RentalRules::fail('reservation', "Esta reserva já tem o contrato {$open}.");
        }

        $warnings = $this->rules->assertParties($branchId, $r['customer_id'], $r['driver_id'], [], false);

        return [[
            'reservation_id' => $r['id'], 'customer_id' => $r['customer_id'], 'driver_id' => $r['driver_id'],
            'return_branch_id' => $r['return_branch_id'], 'reserved_category_id' => $r['category_id'],
            'category_id' => $r['category_id'], 'model_id' => $r['model_id'], 'vehicle_id' => $r['vehicle_id'],
            'extras' => $r['extras'], 'manual_discount_bp' => $r['manual_discount_bp'],
            'expected_return_at' => CarbonImmutable::parse($r['return_at']), 'original_return_at' => CarbonImmutable::parse($r['return_at']),
            'currency' => $r['currency'], 'quote' => $r['quote'], 'deposit_amount' => (int) $r['deposit_amount'],
        ], $warnings];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{0: array<string, mixed>, 1: list<string>}
     */
    private function walkIn(array $data, int $branchId): array
    {
        $vehicle = $this->fleet->handle((int) $data['vehicle_id']);
        if ($vehicle === null || $vehicle['branch_id'] !== $branchId || ! $vehicle['available']) {
            RentalRules::fail('vehicle_id', 'A viatura escolhida não está livre para este período.');
        }

        /** @var CarbonImmutable $return */
        $return = $data['expected_return_at'];
        if ($return->lessThanOrEqualTo(now())) {
            RentalRules::fail('expected_return_at', 'A devolução prevista tem de ser posterior a agora.');
        }
        if ($return->greaterThan(now()->addDays(QuotePrice::MAX_DAYS))) {
            RentalRules::fail('expected_return_at', 'A duração máxima de um contrato é de '.QuotePrice::MAX_DAYS.' dias.');
        }

        $driverId = isset($data['driver_id']) ? (int) $data['driver_id'] : null;
        $warnings = $this->rules->assertParties($branchId, (int) $data['customer_id'], $driverId, [], false);

        return [[
            'customer_id' => (int) $data['customer_id'], 'driver_id' => $driverId,
            'return_branch_id' => (int) $data['return_branch_id'], 'reserved_category_id' => $vehicle['category_id'],
            'category_id' => $vehicle['category_id'], 'model_id' => $vehicle['model_id'], 'vehicle_id' => $vehicle['id'],
            'extras' => $data['extras'] ?? [], 'manual_discount_bp' => 0,
            'expected_return_at' => $return, 'original_return_at' => $return,
        ], $warnings];
    }
}
