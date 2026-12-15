<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Enums\TargetType;
use App\Modules\Pricing\Domain\Models\RatePlan;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RF-08 / P3: copia um tarifário (itens e escalões) para a mesma delegação (nova versão) ou para outra.
 * A cópia fica **inactiva** (RN-05). Para outra delegação: preços de viaturas não se copiam (as viaturas são da delegação)
 * e os preços de época só se copiam se existir lá uma época com o mesmo nome.
 */
class CopyRatePlan
{
    /**
     * @return array{plan: RatePlan, skipped: int}
     */
    public function handle(RatePlan $source, int $branchId, string $code, string $name): array
    {
        try {
            return DB::transaction(function () use ($source, $branchId, $code, $name) {
                SinglePriceGuard::lockBranch($branchId);

                $copy = $source->replicate(['created_at', 'updated_at']);
                $copy->fill(['branch_id' => $branchId, 'code' => $code, 'name' => $name, 'is_active' => false]);
                $copy->save();

                $sameBranch = $branchId === $source->branch_id;
                $seasonMap = $sameBranch ? null : Season::query()->withoutGlobalScopes()->where('branch_id', $branchId)->pluck('id', 'name');
                $sourceSeasons = Season::query()->withoutGlobalScopes()->where('branch_id', $source->branch_id)->pluck('name', 'id');
                $skipped = 0;

                $items = RatePlanItem::query()->withoutGlobalScopes()->with('bands')->where('rate_plan_id', $source->id)->get();
                foreach ($items as $item) {
                    $seasonId = $item->season_id;
                    if (! $sameBranch) {
                        if ($item->target_type === TargetType::Vehicle) {
                            $skipped++;

                            continue;
                        }
                        if ($seasonId !== null) {
                            $seasonId = $seasonMap->get($sourceSeasons->get($seasonId));
                            if ($seasonId === null) {
                                $skipped++;

                                continue;
                            }
                        }
                    }

                    $new = $item->replicate(['created_at', 'updated_at', 'season_key']);
                    $new->fill(['rate_plan_id' => $copy->id, 'branch_id' => $branchId, 'season_id' => $seasonId]);
                    $new->save();
                    $new->bands()->insert($item->bands->map(fn ($b) => [
                        'rate_plan_item_id' => $new->id, 'unit' => $b->unit->value, 'from_hours' => $b->from_hours,
                        'to_hours' => $b->to_hours, 'amount' => $b->amount,
                    ])->all());
                }

                activity('pricing')->event('copied')->performedOn($copy)
                    ->withProperties(['from' => $source->id, 'from_branch' => $source->branch_id, 'skipped' => $skipped])
                    ->log("Tarifário copiado de {$source->code}");

                return ['plan' => $copy, 'skipped' => $skipped];
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['code' => 'Já existe um tarifário com este código nessa delegação.']);
        }
    }
}
