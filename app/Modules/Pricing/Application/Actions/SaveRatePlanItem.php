<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-02 / RF-03: item de preço com escalões (substituídos em bloco). */
class SaveRatePlanItem
{
    /**
     * @param  array<string, mixed>  $data  validado (RatePlanItemRules)
     */
    public function handle(RatePlan $plan, array $data, ?RatePlanItem $item = null): RatePlanItem
    {
        try {
            return DB::transaction(function () use ($plan, $data, $item) {
                SinglePriceGuard::lockBranch($plan->branch_id);

                $item ??= new RatePlanItem(['rate_plan_id' => $plan->id, 'branch_id' => $plan->branch_id]);
                $item->fill(Arr::only($data, ['target_type', 'target_id', 'season_id', 'km_included_per_day', 'extra_km_amount', 'deposit_amount']));
                $item->save();

                /** @var list<array{unit: string, from_hours: int|string, to_hours: int|string|null, amount: int|string}> $raw */
                $raw = $data['bands'];
                $bands = collect($raw)->sortBy('from_hours')->values()
                    ->map(fn (array $b) => [
                        'rate_plan_item_id' => $item->id, 'unit' => $b['unit'], 'from_hours' => (int) $b['from_hours'],
                        'to_hours' => $b['to_hours'] === null ? null : (int) $b['to_hours'], 'amount' => (int) $b['amount'],
                    ])->all();

                $item->bands()->delete();
                $item->bands()->insert($bands);

                SinglePriceGuard::assertNoConflict($plan, $item->id, 'target_id');

                activity('pricing')->event('bands-updated')->performedOn($item)
                    ->withProperties(['rate_plan' => $plan->code, 'bands' => array_map(fn (array $b) => Arr::except($b, ['rate_plan_item_id']), $bands)])
                    ->log("Escalões do tarifário {$plan->code} actualizados");

                return $item;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['target_id' => 'Este tarifário já tem um preço para este alvo nesta época.']);
        }
    }
}
