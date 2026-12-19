<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Rentals\Application\Events\RentalCheckedOut;
use App\Modules\Rentals\Application\RentalLocking;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Models\RentalAdditionalDriver;
use App\Modules\Rentals\Domain\Models\RentalChecklistMark;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalDamage;
use App\Modules\Reservations\Application\Actions\MarkReservationConverted;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use App\Modules\Reservations\Application\Actions\ReservationForRental;
use Carbon\CarbonImmutable;

/**
 * RF-03 / RF-04: entrega da viatura. Bloqueios pela ordem (delegação, categoria) → contrato → reserva → viatura (RentalLocking).
 * Viatura «Alugada», km na Frota, reserva convertida, contrato «em curso» com a fotografia de preço.
 */
class CheckOutRental
{
    public function __construct(
        private readonly RentalFleet $fleet,
        private readonly RentalRules $rules,
        private readonly RentalCapacity $capacity,
        private readonly ReservationForRental $reservations,
        private readonly MarkReservationConverted $converted,
        private readonly QuotePrice $quotes,
        private readonly RentalLocking $locking,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validado (CheckOutRequest)
     * @return array{0: RentalContract, 1: list<string>}
     */
    public function handle(RentalContract $contract, array $data, User $by): array
    {
        $vehicle = $this->fleet->handle((int) $data['vehicle_id']);
        if ($vehicle === null || $vehicle['branch_id'] !== $contract->branch_id) {
            RentalRules::fail('vehicle_id', 'A viatura escolhida não está livre para este período.');
        }

        $driverId = (int) $data['driver_id'];
        $additional = array_values(array_map('intval', $data['additional_drivers'] ?? []));
        $warnings = $this->rules->assertParties($contract->branch_id, $contract->customer_id, $driverId, $additional, true);

        $reason = trim((string) ($data['upgrade_reason'] ?? ''));

        // Categoria reservada actual (a reserva pode ter mudado depois de o contrato ser aberto) e categoria da viatura.
        $categories = fn () => [
            $contract->reservation_id !== null
                ? (int) ($this->reservations->handle($contract->reservation_id, $contract->branch_id)['category_id'] ?? $contract->reserved_category_id)
                : $contract->reserved_category_id,
            $vehicle['category_id'],
        ];

        $saved = $this->locking->run($contract->branch_id, $categories, function (array $locked) use ($contract, $data, $by, $vehicle, $driverId, $additional, $reason) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            RentalRules::assertStatus($c, ContractStatus::Open);

            $reservedModelId = $c->model_id;
            if ($c->reservation_id !== null) {
                // Vale a versão actual da reserva, bloqueada até ao fim (preço, datas, extras, categoria).
                $r = $this->reservations->handle($c->reservation_id, $c->branch_id, lock: true)
                    ?? RentalRules::fail('reservation', 'A reserva já não está confirmada.');
                if ((int) $r['category_id'] !== $locked[0]) {
                    return null;
                }
                $reservedModelId = $r['model_id'] === null ? null : (int) $r['model_id'];
                $c->fill([
                    'reserved_category_id' => (int) $r['category_id'],
                    'expected_return_at' => CarbonImmutable::parse($r['return_at']), 'original_return_at' => CarbonImmutable::parse($r['return_at']),
                    'extras' => $r['extras'], 'manual_discount_bp' => $r['manual_discount_bp'], 'quote' => $r['quote'],
                    'currency' => $r['currency'], 'deposit_amount' => (int) $r['deposit_amount'], 'return_branch_id' => $r['return_branch_id'],
                ]);
            } elseif (isset($data['expected_return_at'])) {
                $c->expected_return_at = $data['expected_return_at'];
                $c->original_return_at = $data['expected_return_at'];
            }

            // C7: categoria (ou modelo) diferente da reservada exige motivo; o preço não muda.
            $upgrade = $vehicle['category_id'] !== $c->reserved_category_id
                || ($c->reservation_id !== null && $reservedModelId !== null && $vehicle['model_id'] !== $reservedModelId);
            if ($upgrade && $reason === '') {
                RentalRules::fail('upgrade_reason', 'A viatura é de outra categoria ou modelo: indique o motivo.');
            }

            $now = CarbonImmutable::now();
            if ($c->expected_return_at->lessThanOrEqualTo($now)) {
                RentalRules::fail('expected_return_at', 'A devolução prevista já passou. Corrija a data antes de entregar a viatura.');
            }

            $this->capacity->handle(
                ['branch_id' => $c->branch_id, 'category_id' => $vehicle['category_id'], 'vehicle_id' => $vehicle['id']],
                $now, $c->expected_return_at->addMinutes($c->buffer_minutes), $c->reservation_id,
            );

            if ($c->reservation_id !== null) {
                $this->converted->handle($c->reservation_id, $c->branch_id);
            } else {
                // RN-06: walk-in cotado agora, pela viatura entregue.
                $quote = $this->quotes->handle([
                    'branch_id' => $c->branch_id, 'vehicle_id' => $vehicle['id'], 'category_id' => $vehicle['category_id'],
                    'pickup_at' => $now, 'return_at' => $c->expected_return_at, 'extras' => $c->extrasMap(), 'customer_id' => $c->customer_id,
                ]);
                $c->fill(['quote' => $quote, 'currency' => $quote['currency'], 'deposit_amount' => (int) $quote['deposit']]);
            }

            if ($c->deposit_amount > 0 && empty($data['deposit_method'])) {
                RentalRules::fail('deposit_method', 'Registe a forma da caução.');
            }

            $this->fleet->checkOut($vehicle['id'], $c->branch_id, (int) $data['out_km'], $by);

            $c->fill([
                'status' => ContractStatus::Active, 'vehicle_id' => $vehicle['id'], 'category_id' => $vehicle['category_id'],
                'model_id' => $vehicle['model_id'], 'driver_id' => $driverId, 'upgrade_reason' => $upgrade ? $reason : null,
                'checked_out_at' => $now, 'checked_out_by' => $by->id, 'out_km' => (int) $data['out_km'], 'out_fuel' => (int) $data['out_fuel'],
                'deposit_method' => $c->deposit_amount > 0 ? $data['deposit_method'] : null,
                'deposit_reference' => $c->deposit_amount > 0 ? ($data['deposit_reference'] ?? null) : null,
            ])->save();

            foreach ($additional as $id) {
                RentalAdditionalDriver::query()->create(['contract_id' => $c->id, 'driver_id' => $id]);
            }
            foreach ($data['damages'] ?? [] as $d) {
                RentalDamage::query()->create([
                    'contract_id' => $c->id, 'branch_id' => $c->branch_id, 'vehicle_id' => $vehicle['id'], 'stage' => 'out',
                    'zone' => $d['zone'], 'type' => $d['type'], 'severity' => $d['severity'], 'description' => $d['description'] ?? null,
                    'status' => DamageStatus::Recorded, 'created_by' => $by->id,
                ]);
            }
            foreach ($data['checklist'] ?? [] as $itemId => $mark) {
                RentalChecklistMark::query()->create(['contract_id' => $c->id, 'item_id' => (int) $itemId, 'stage' => 'out', 'present' => (bool) $mark['present'], 'note' => $mark['note'] ?? null]);
            }

            // Pagamentos (Y2, Y4): conta do contrato e caução recebida, na mesma transacção.
            event(RentalAmountDue::for($c));
            event(new RentalCheckedOut($c->id, (int) $c->deposit_amount, $c->deposit_method?->value, $c->deposit_reference, $by->id));

            activity('rentals')->event('checked-out')->causedBy($by)->performedOn($c)
                ->withProperties(['vehicle_id' => $vehicle['id'], 'km' => (int) $data['out_km']])->log("Viatura {$vehicle['plate']} entregue");

            return $c;
        }, 'vehicle_id');

        return [$saved, $warnings];
    }
}
