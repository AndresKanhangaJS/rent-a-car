<?php

namespace App\Modules\Rentals\Application;

use App\Modules\Pricing\Application\Actions\SettleRental;
use App\Modules\Rentals\Domain\Enums\AdjustmentKind;
use App\Modules\Rentals\Domain\Enums\DamageStatus;
use App\Modules\Rentals\Domain\Models\BranchFuelRate;
use App\Modules\Rentals\Domain\Models\BranchRentalSettings;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonInterface;

/**
 * RF-08: encargos do contrato (combustível C1, itens em falta C11, danos C3, ajustes C9) e apuramento por `SettleRental`.
 * Valores introduzidos na convenção do tarifário (com ou sem imposto, como os preços).
 */
class RentalSettlement
{
    public function __construct(private readonly SettleRental $settle) {}

    /**
     * `$override`: dados ainda não gravados (pré-visualização do check-in ou do fecho).
     *
     * @param  array{in_km?: int, in_fuel?: int, returned_at?: CarbonInterface, checklist?: array<int, array{present: bool, amount: int|null}>, damages?: array<int, int>, adjustments?: list<array{kind: AdjustmentKind, amount: int}>}  $override
     * @return array{settlement: array<string, mixed>, warnings: list<string>}
     */
    public function handle(RentalContract $c, array $override = []): array
    {
        $warnings = [];
        $charges = [];
        $quote = (array) $c->quote;
        $inFuel = $override['in_fuel'] ?? $c->in_fuel;
        $inKm = $override['in_km'] ?? $c->in_km;
        $returnedAt = $override['returned_at'] ?? $c->checked_in_at ?? now();

        // C1: combustível em falta.
        $missing = max(0, (int) $c->out_fuel - (int) $inFuel);
        if ($missing > 0) {
            $rate = BranchFuelRate::query()->withoutGlobalScopes()->where('branch_id', $c->branch_id)->where('category_id', $c->category_id)->value('quarter_amount');
            $currency = BranchRentalSettings::forBranch($c->branch_id)->fuel_currency;
            if ($rate === null || $currency !== $c->currency) {
                $warnings[] = 'Combustível em falta sem valor configurado para esta categoria e moeda: não foi cobrado.';
            } else {
                $charges[] = ['type' => 'fuel', 'description' => "Combustível em falta ({$missing}/4 de depósito)", 'quantity' => $missing, 'unit_amount' => (int) $rate, 'amount' => Amount::mul($missing, (int) $rate)];
            }
        }

        // C11: itens da lista de verificação em falta na devolução, com valor.
        $checklist = $override['checklist'] ?? $c->checklist()->where('stage', 'in')->get()
            ->mapWithKeys(fn ($m) => [$m->item_id => ['present' => $m->present, 'amount' => $m->amount]])->all();
        $names = RentalChecklistItem::query()->pluck('name', 'id');
        foreach ($checklist as $itemId => $mark) {
            if (! $mark['present'] && ($mark['amount'] ?? 0) > 0) {
                $charges[] = ['type' => 'checklist', 'description' => 'Em falta: '.($names[$itemId] ?? 'item'), 'amount' => (int) $mark['amount']];
            }
        }

        // C3: danos novos avaliados.
        foreach ($c->damages()->withoutGlobalScopes()->where('stage', 'in')->get() as $d) {
            $amount = $override['damages'][$d->id] ?? ($d->status === DamageStatus::Assessed ? $d->amount : null);
            if ($amount !== null && $amount > 0) {
                $charges[] = ['type' => 'damage', 'description' => "Dano: {$d->zone->label()}, {$d->type->label()}", 'amount' => $amount];
            }
        }

        // C9: ajustes (os gravados e os novos).
        $adjustments = [
            ...$c->adjustments()->get()->map(fn ($a) => ['kind' => $a->kind, 'amount' => $a->amount])->all(),
            ...($override['adjustments'] ?? []),
        ];
        foreach ($adjustments as $a) {
            $kind = $a['kind'] instanceof AdjustmentKind ? $a['kind'] : AdjustmentKind::from((string) $a['kind']);
            $charges[] = ['type' => 'adjustment', 'description' => $kind->label(), 'amount' => (int) $a['amount']];
        }

        $km = $c->previous_legs_km + max(0, (int) $inKm - (int) $c->out_km);
        $settlement = $this->settle->handle($quote, $c->branch_id, $c->expected_return_at, $returnedAt, $km, $charges);

        return ['settlement' => $settlement, 'warnings' => $warnings];
    }
}
