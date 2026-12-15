<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Application\SinglePriceGuard;
use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-04: épocas. Uma época com preços próprios associados não pode passar a percentual. */
class SaveSeason
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?Season $season = null): Season
    {
        $data['adjustment_bp'] = ($data['mode'] ?? null) === SeasonMode::Percent->value ? $data['adjustment_bp'] : null;
        $branchId = $season->branch_id ?? (int) $data['branch_id'];

        try {
            return DB::transaction(function () use ($data, $season, $branchId) {
                // Mesmo lock dos preços: não corre ao mesmo tempo que a criação de um item desta época.
                SinglePriceGuard::lockBranch($branchId);

                if ($season !== null && ($data['mode'] ?? null) === SeasonMode::Percent->value
                    && RatePlanItem::query()->withoutGlobalScopes()->where('season_id', $season->id)->exists()) {
                    throw ValidationException::withMessages(['mode' => 'Esta época tem preços próprios em tarifários. Remova-os antes de mudar para percentagem.']);
                }

                $season ??= new Season(['branch_id' => $branchId]);
                unset($data['branch_id']);
                $season->fill($data)->save();

                return $season;
            });
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma época com este nome nesta delegação.']);
        }
    }
}
