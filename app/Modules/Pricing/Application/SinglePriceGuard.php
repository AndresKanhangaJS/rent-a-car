<?php

namespace App\Modules\Pricing\Application;

use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\RatePlan;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * RN-05 / P11: «vários tarifários para a mesma viatura, mas só um activo» — por alvo + época + delegação,
 * entre tarifários activos com vigências sobrepostas. Serializa as alterações de preços da delegação
 * bloqueando a linha de configuração (corridas entre dois gestores).
 */
final class SinglePriceGuard
{
    /** Chamar dentro de uma transacção. */
    public static function lockBranch(int $branchId): void
    {
        DB::table('branch_pricing_settings')->insertOrIgnore(['branch_id' => $branchId, 'grace_minutes' => 0, 'created_at' => now(), 'updated_at' => now()]);
        BranchPricingSettings::query()->withoutGlobalScopes()->whereKey($branchId)->lockForUpdate()->first();
    }

    /**
     * @param  string  $field  campo onde mostrar o erro
     *
     * @throws ValidationException
     */
    public static function assertNoConflict(RatePlan $plan, ?int $itemId = null, string $field = 'is_active'): void
    {
        if (! $plan->is_active) {
            return;
        }

        $conflict = DB::table('rate_plan_items as i')
            ->join('rate_plan_items as o', function ($join) {
                $join->on('o.branch_id', '=', 'i.branch_id')->on('o.target_type', '=', 'i.target_type')
                    ->on('o.target_id', '=', 'i.target_id')->on('o.season_key', '=', 'i.season_key')
                    ->on('o.rate_plan_id', '<>', 'i.rate_plan_id');
            })
            ->join('rate_plans as p', 'p.id', '=', 'o.rate_plan_id')
            ->where('i.rate_plan_id', $plan->id)
            ->when($itemId !== null, fn ($q) => $q->where('i.id', $itemId))
            ->where('p.is_active', true)
            ->where('p.valid_from', '<=', $plan->valid_to?->toDateString() ?? '9999-12-31')
            ->where(fn ($q) => $q->whereNull('p.valid_to')->orWhere('p.valid_to', '>=', $plan->valid_from->toDateString()))
            ->value('p.code');

        if ($conflict !== null) {
            throw ValidationException::withMessages([$field => "Já existe um preço activo para esta viatura/modelo/categoria nesta época (tarifário {$conflict}). Desactive-o primeiro."]);
        }
    }
}
