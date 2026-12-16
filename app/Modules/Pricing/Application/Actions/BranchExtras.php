<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\Currency;
use App\Modules\Pricing\Domain\Models\Extra;

/** API pública de Preços para formulários de outros módulos (Reservas RF-01): extras activos da delegação. */
class BranchExtras
{
    /**
     * @return list<array{id: int, code: string, name: string, currency: string, max_quantity: int, charge_unit_label: string}>
     */
    public function handle(int $branchId): array
    {
        return array_values(Extra::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('is_active', true)
            ->orderBy('name')->limit(200)->get()
            ->map(fn (Extra $e) => [
                'id' => $e->id, 'code' => $e->code, 'name' => $e->name, 'currency' => $e->currency,
                'max_quantity' => $e->max_quantity, 'charge_unit_label' => $e->charge_unit->label(),
            ])->all());
    }

    /**
     * Casas decimais por moeda (para apresentar valores).
     *
     * @return array<string, int>
     */
    public function decimals(): array
    {
        return Currency::query()->pluck('decimals', 'code')->map(fn ($d) => (int) $d)->all();
    }

    /**
     * Moedas activas (padrão primeiro), para formulários.
     *
     * @return list<array{value: string, label: string}>
     */
    public function currencies(): array
    {
        return array_values(Currency::query()->where('is_active', true)->orderByDesc('is_default')->orderBy('code')->pluck('code')
            ->map(fn ($c) => ['value' => (string) $c, 'label' => (string) $c])->all());
    }
}
