<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Models\RatePlan;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-01: criar/editar tarifário. Delegação e moeda são imutáveis depois de criado (os valores dependem da moeda). */
class SaveRatePlan
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?RatePlan $plan = null): RatePlan
    {
        $branchId = $plan->branch_id ?? (int) $data['branch_id'];

        try {
            return DB::transaction(function () use ($data, $plan, $branchId) {
                SinglePriceGuard::lockBranch($branchId);

                $plan = $plan === null
                    ? new RatePlan(['branch_id' => $branchId, 'currency' => $data['currency']])
                    : RatePlan::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($plan->id); // estado actual, sob lock
                $plan->fill(Arr::except($data, ['branch_id', 'currency', ...($plan->exists ? ['code'] : [])]));
                $plan->save();

                SinglePriceGuard::assertNoConflict($plan);

                return $plan;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Já existe um tarifário com este código nesta delegação.']);
        }
    }
}
