<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Rentals\Application\RentalLocking;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalVehicleSwap;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use Carbon\CarbonImmutable;

/**
 * RF-06 / C6: troca a viatura de um contrato em curso (avaria, sinistro). A anterior volta com km e estado escolhido;
 * a nova sai com km e combustível. O preço não muda. Os km da viatura anterior somam no apuramento.
 */
class SwapRentalVehicle
{
    public function __construct(
        private readonly RentalFleet $fleet,
        private readonly RentalCapacity $capacity,
        private readonly RentalLocking $locking,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validado (SwapVehicleRequest)
     */
    public function handle(RentalContract $contract, array $data, User $by): RentalContract
    {
        $new = $this->fleet->handle((int) $data['vehicle_id']);
        if ($new === null || $new['branch_id'] !== $contract->branch_id || $new['id'] === $contract->vehicle_id) {
            RentalRules::fail('vehicle_id', 'Escolha outra viatura disponível na delegação do contrato.');
        }

        $categories = fn () => [(int) RentalContract::query()->withoutGlobalScopes()->whereKey($contract->id)->value('category_id'), $new['category_id']];

        return $this->locking->run($contract->branch_id, $categories, function (array $locked) use ($contract, $data, $by, $new) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            if ($c->category_id !== $locked[0]) {
                return null; // trocada entretanto por outro pedido
            }
            RentalRules::assertStatus($c, ContractStatus::Active);
            if ($c->vehicle_id === $new['id']) {
                RentalRules::fail('vehicle_id', 'Escolha outra viatura disponível na delegação do contrato.');
            }

            $this->capacity->handle(
                ['branch_id' => $c->branch_id, 'category_id' => $new['category_id'], 'vehicle_id' => $new['id']],
                CarbonImmutable::now(), $c->expected_return_at->addMinutes($c->buffer_minutes), null, $c->id,
            );

            $oldId = (int) $c->vehicle_id;
            $old = $this->fleet->handle($oldId);
            $this->fleet->checkIn($oldId, (int) $data['from_km'], (int) $old['branch_id'], (int) $data['from_status_id'], $data['status_reason'] ?? null, $by, 'from_km');
            $this->fleet->checkOut($new['id'], $c->branch_id, (int) $data['to_km'], $by, 'to_km');

            RentalVehicleSwap::query()->create([
                'contract_id' => $c->id, 'from_vehicle_id' => $oldId, 'to_vehicle_id' => $new['id'],
                'from_km' => (int) $data['from_km'], 'from_fuel' => (int) $data['from_fuel'], 'to_km' => (int) $data['to_km'], 'to_fuel' => (int) $data['to_fuel'],
                'from_status_id' => (int) $data['from_status_id'], 'reason' => trim((string) $data['reason']), 'created_by' => $by->id, 'created_at' => now(),
            ]);

            $c->fill([
                'previous_legs_km' => $c->previous_legs_km + max(0, (int) $data['from_km'] - (int) $c->out_km),
                'vehicle_id' => $new['id'], 'category_id' => $new['category_id'], 'model_id' => $new['model_id'],
                'out_km' => (int) $data['to_km'], 'out_fuel' => (int) $data['to_fuel'],
            ])->save();

            activity('rentals')->event('vehicle-swapped')->causedBy($by)->performedOn($c)
                ->withProperties(['from' => $oldId, 'to' => $new['id'], 'reason' => $data['reason']])->log("Viatura trocada por {$new['plate']}");

            return $c;
        }, 'vehicle_id');
    }
}
