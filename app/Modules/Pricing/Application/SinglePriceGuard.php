<?php

namespace App\Modules\Pricing\Application;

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
    /**
     * Chamar dentro de uma transacção. `on duplicate key update` pede logo o lock exclusivo da linha
     * (um insert ignorado + select for update deixava S e depois X: deadlock entre dois gestores).
     */
    public static function lockBranch(int $branchId): void
    {
        $now = now()->toDateTimeString();
        DB::statement('insert into branch_pricing_settings (branch_id, grace_minutes, created_at, updated_at) values (?, 0, ?, ?) on duplicate key update branch_id = branch_id', [$branchId, $now, $now]);
    }

    /**
     * Várias delegações sempre pela mesma ordem (importações), para não haver deadlock entre si.
     *
     * @param  list<int>  $branchIds
     */
    public static function lockBranches(array $branchIds): void
    {
        $ids = array_values(array_unique($branchIds));
        sort($ids);
        foreach ($ids as $id) {
            self::lockBranch($id);
        }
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
            // Leitura bloqueante: vê a última versão confirmada, mesmo dentro de uma transacção com snapshot antigo.
            ->sharedLock()
            ->value('p.code');

        if ($conflict !== null) {
            throw ValidationException::withMessages([$field => "Já existe um preço activo para esta viatura/modelo/categoria nesta época (tarifário {$conflict}). Desactive-o primeiro."]);
        }
    }
}
