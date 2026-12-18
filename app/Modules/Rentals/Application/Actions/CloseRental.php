<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Application\RentalSettlement;
use App\Modules\Rentals\Domain\Enums\AdjustmentKind;
use App\Modules\Rentals\Domain\Enums\ChecklistStatus;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Models\RentalAdjustment;
use App\Modules\Rentals\Domain\Models\RentalChecklistMark;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalDamage;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use App\Modules\Shared\Domain\Money\Amount;
use Illuminate\Support\Facades\DB;

/**
 * RF-09 / RN-11 / RN-12 / C27: avalia danos e itens em falta por avaliar (gestor), regista ajustes e fecha. Ajustes que reduzem o total ficam limitados
 * à percentagem do papel (tabela de limites de Reservas), excepto para quem aprova (gestor, direcção).
 * Fechado, o total fica fotografado e imutável (RN-15).
 */
class CloseRental
{
    public function __construct(
        private readonly RentalSettlement $settlement,
        private readonly RentalCapacity $capacity,
    ) {}

    /**
     * @param  array{damages?: array<int|string, int>, checklist?: array<int|string, int>, adjustments?: list<array{kind: string, amount: int, reason: string}>}  $data
     * @return array{0: RentalContract, 1: list<string>}
     */
    public function handle(RentalContract $contract, array $data, User $by, bool $close): array
    {
        $approver = $by->hasPermissionTo(Permission::RentalsApprove->value);
        if (($data['damages'] ?? []) !== [] && ! $approver) {
            RentalRules::fail('damages', 'Só o gestor pode avaliar danos.');
        }
        if (($data['checklist'] ?? []) !== [] && ! $approver) {
            RentalRules::fail('checklist', 'Só o gestor pode avaliar itens em falta.');
        }

        return DB::transaction(function () use ($contract, $data, $by, $close, $approver) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            RentalRules::assertStatus($c, ContractStatus::Returned);

            foreach ($data['damages'] ?? [] as $id => $amount) {
                $damage = RentalDamage::query()->withoutGlobalScopes()->where('contract_id', $c->id)->where('stage', 'in')->find((int) $id)
                    ?? RentalRules::fail('damages', 'Dano inexistente neste contrato.');
                $damage->fill(['amount' => (int) $amount, 'status' => DamageStatus::Assessed, 'assessed_by' => $by->id, 'assessed_at' => now()])->save();
            }
            foreach ($data['checklist'] ?? [] as $itemId => $amount) {
                // Chave composta: actualiza por query (nunca save()).
                $updated = RentalChecklistMark::query()->where('contract_id', $c->id)->where('item_id', (int) $itemId)->where('stage', 'in')
                    ->where('present', false)->whereNotNull('status')
                    ->update(['amount' => (int) $amount, 'status' => ChecklistStatus::Assessed->value, 'assessed_by' => $by->id, 'assessed_at' => now()]);
                if ($updated === 0) {
                    RentalRules::fail('checklist', 'Item em falta inexistente neste contrato.');
                }
            }

            $new = array_map(fn (array $a) => [
                'kind' => AdjustmentKind::from($a['kind']),
                'amount' => AdjustmentKind::from($a['kind'])->isReduction() ? -abs((int) $a['amount']) : abs((int) $a['amount']),
                'reason' => trim($a['reason']),
            ], $data['adjustments'] ?? []);

            // RN-12: reduções acumuladas face ao total sem ajustes.
            if (! $approver && $new !== []) {
                $base = $this->totalWithoutAdjustments($c);
                $reductions = -array_sum(array_filter([...$c->adjustments()->pluck('amount')->all(), ...array_column($new, 'amount')], fn (int $v) => $v < 0));
                $max = $this->capacity->maxDiscountBp($by);
                if ($reductions > Amount::percent(max(0, $base), $max)) {
                    RentalRules::fail('adjustments', 'O ajuste máximo para o seu perfil é '.rtrim(rtrim(number_format($max / 100, 2, ',', ''), '0'), ',').'% do total.');
                }
            }

            foreach ($new as $a) {
                RentalAdjustment::query()->create(['contract_id' => $c->id, 'kind' => $a['kind'], 'amount' => $a['amount'], 'reason' => $a['reason'], 'created_by' => $by->id, 'created_at' => now()]);
            }

            ['settlement' => $s, 'warnings' => $warnings] = $this->settlement->handle($c);
            $c->fill(['settlement' => $s, 'subtotal' => $s['subtotal'], 'tax_total' => $s['tax_total'], 'total' => $s['total']]);

            if ($close) {
                if ($c->damages()->withoutGlobalScopes()->where('stage', 'in')->where('status', DamageStatus::Pending)->exists()) {
                    RentalRules::fail('damages', 'Há danos por avaliar.');
                }
                if ($c->checklist()->where('stage', 'in')->where('status', ChecklistStatus::Pending->value)->exists()) {
                    RentalRules::fail('checklist', 'Há itens em falta por avaliar.');
                }
                $c->fill(['status' => ContractStatus::Closed, 'closed_at' => now(), 'closed_by' => $by->id]);
            }
            $c->save();
            event(RentalAmountDue::for($c));

            if ($new !== [] || ($data['damages'] ?? []) !== [] || ($data['checklist'] ?? []) !== []) {
                activity('rentals')->event('assessed')->causedBy($by)->performedOn($c)
                    ->withProperties(['damages' => $data['damages'] ?? [], 'checklist' => $data['checklist'] ?? [], 'adjustments' => array_map(fn ($a) => ['kind' => $a['kind']->value, 'amount' => $a['amount'], 'reason' => $a['reason']], $new)])
                    ->log('Danos e ajustes registados');
            }
            if ($close) {
                activity('rentals')->event('closed')->causedBy($by)->performedOn($c)->withProperties(['total' => $c->total])->log('Contrato fechado');
            }

            return [$c, $warnings];
        }, 3);
    }

    private function totalWithoutAdjustments(RentalContract $c): int
    {
        $lines = (array) ($this->settlement->handle($c)['settlement']['lines'] ?? []);

        return array_sum(array_map(fn (array $l) => ($l['type'] ?? '') === 'adjustment' ? 0 : (int) $l['gross'], $lines));
    }
}
