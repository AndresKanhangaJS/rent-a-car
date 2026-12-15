<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Enums\SeasonMode;
use App\Modules\Pricing\Domain\Models\RatePlanItem;
use App\Modules\Pricing\Domain\Models\Season;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

/** RF-04: épocas. Uma época com preços próprios associados não pode passar a percentual. */
class SaveSeason
{
    /**
     * @param  array<string, mixed>  $data  validado
     */
    public function handle(array $data, ?Season $season = null): Season
    {
        if ($season !== null && ($data['mode'] ?? null) === SeasonMode::Percent->value
            && RatePlanItem::query()->withoutGlobalScopes()->where('season_id', $season->id)->exists()) {
            throw ValidationException::withMessages(['mode' => 'Esta época tem preços próprios em tarifários. Remova-os antes de mudar para percentagem.']);
        }

        $data['adjustment_bp'] = ($data['mode'] ?? null) === SeasonMode::Percent->value ? $data['adjustment_bp'] : null;

        try {
            $season ??= new Season(['branch_id' => (int) $data['branch_id']]);
            unset($data['branch_id']);
            $season->fill($data)->save();

            return $season;
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Já existe uma época com este nome nesta delegação.']);
        }
    }
}
