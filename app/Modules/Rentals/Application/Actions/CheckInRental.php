<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\RentalFleet;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Application\Actions\SettleRental;
use App\Modules\Rentals\Application\ChecklistCharges;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Application\RentalSettlement;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Models\RentalChecklistMark;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalDamage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RF-07 / RN-13: devolução. Regista km, combustível, danos novos («por avaliar») e itens em falta; a viatura passa para a
 * delegação de devolução e para o estado escolhido; o contrato fica «devolvido» com o apuramento (RF-08).
 */
class CheckInRental
{
    public function __construct(
        private readonly RentalFleet $fleet,
        private readonly RentalSettlement $settlement,
        private readonly ChecklistCharges $checklist,
        private readonly SettleRental $pricing,
    ) {}

    /**
     * C25: a hora de devolução só pode recuar até à tolerância de atraso sem aprovação; mais do que isso pede
     * `rentals.contracts.approve` e motivo. Devolve o motivo a gravar (null se não recuou além da tolerância).
     */
    public function assertReturnTime(RentalContract $c, CarbonImmutable $returnedAt, ?string $reason, User $by): ?string
    {
        $now = CarbonImmutable::now();
        if ($returnedAt->lessThan($c->checked_out_at) || $returnedAt->greaterThan($now->addMinutes(5))) {
            RentalRules::fail('returned_at', 'A hora de devolução tem de estar entre a entrega e agora.');
        }

        $grace = $this->pricing->graceMinutes($c->branch_id);
        if (! $returnedAt->lessThan($now->startOfMinute()->subMinutes($grace))) {
            return null;
        }
        if (! $by->hasPermissionTo(Permission::RentalsApprove->value)) {
            RentalRules::fail('returned_at', "Só o gestor pode registar uma devolução mais de {$grace} min antes da hora actual.");
        }
        $reason = trim((string) $reason);
        if ($reason === '') {
            RentalRules::fail('return_time_reason', 'Indique o motivo da hora de devolução.');
        }

        return $reason;
    }

    /**
     * @param  array<string, mixed>  $data  validado (CheckInRequest)
     * @return array{0: RentalContract, 1: list<string>}
     */
    public function handle(RentalContract $contract, array $data, User $by): array
    {
        return DB::transaction(function () use ($contract, $data, $by) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            RentalRules::assertStatus($c, ContractStatus::Active);

            /** @var CarbonImmutable $returnedAt */
            $returnedAt = $data['returned_at'] ?? CarbonImmutable::now();
            $timeReason = $this->assertReturnTime($c, $returnedAt, $data['return_time_reason'] ?? null, $by);

            $returnBranchId = (int) $data['actual_return_branch_id'];
            $this->fleet->checkIn((int) $c->vehicle_id, (int) $data['in_km'], $returnBranchId, (int) $data['vehicle_status_id'], $data['status_reason'] ?? null, $by);

            foreach ($data['damages'] ?? [] as $d) {
                RentalDamage::query()->create([
                    'contract_id' => $c->id, 'branch_id' => $c->branch_id, 'vehicle_id' => (int) $c->vehicle_id, 'stage' => 'in',
                    'zone' => $d['zone'], 'type' => $d['type'], 'severity' => $d['severity'], 'description' => $d['description'] ?? null,
                    'status' => DamageStatus::Pending, 'created_by' => $by->id,
                ]);
            }
            $charges = $this->checklist->resolve($data['checklist'] ?? [], (string) $c->currency);
            foreach ($data['checklist'] ?? [] as $itemId => $mark) {
                $charge = $charges[(int) $itemId];
                RentalChecklistMark::query()->create([
                    'contract_id' => $c->id, 'item_id' => (int) $itemId, 'stage' => 'in', 'present' => (bool) $mark['present'],
                    'note' => $mark['note'] ?? null, 'amount' => $charge['amount'], 'status' => $charge['status'],
                ]);
            }

            $c->fill([
                'status' => ContractStatus::Returned, 'checked_in_at' => $returnedAt, 'checked_in_by' => $by->id, 'return_time_reason' => $timeReason,
                'actual_return_branch_id' => $returnBranchId, 'in_km' => (int) $data['in_km'], 'in_fuel' => (int) $data['in_fuel'],
            ]);
            ['settlement' => $s, 'warnings' => $warnings] = $this->settlement->handle($c);
            $c->fill(['settlement' => $s, 'subtotal' => $s['subtotal'], 'tax_total' => $s['tax_total'], 'total' => $s['total']])->save();
            event(RentalAmountDue::for($c));

            activity('rentals')->event('checked-in')->causedBy($by)->performedOn($c)
                ->withProperties([
                    'km' => (int) $data['in_km'], 'return_branch_id' => $returnBranchId,
                    'returned_at' => $returnedAt->toIso8601String(), 'recorded_at' => now()->toIso8601String(), 'return_time_reason' => $timeReason,
                ])->log('Viatura devolvida');

            return [$c, $warnings];
        }, 3);
    }
}
