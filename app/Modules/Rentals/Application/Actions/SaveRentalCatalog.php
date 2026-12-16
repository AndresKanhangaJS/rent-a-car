<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Modules\Rentals\Domain\Models\RentalChecklistItem;
use App\Modules\Rentals\Domain\Models\RentalSettings;
use Illuminate\Support\Facades\DB;

/** Configuração da sede: condições gerais (C13) e lista de verificação (C11). Itens não se eliminam, desactivam-se. */
class SaveRentalCatalog
{
    /**
     * @param  array{terms_text: string|null, items: list<array{id: int|null, name: string, is_active: bool, reference_amount: int|null, currency: string|null}>}  $data
     */
    public function handle(array $data): void
    {
        DB::transaction(function () use ($data) {
            $settings = RentalSettings::current();
            $settings->fill(['terms_text' => $data['terms_text']])->save();

            foreach ($data['items'] as $i => $item) {
                $model = $item['id'] !== null ? RentalChecklistItem::query()->findOrFail($item['id']) : new RentalChecklistItem;
                $model->fill([
                    'name' => trim($item['name']), 'is_active' => $item['is_active'], 'sort_order' => $i + 1,
                    'reference_amount' => $item['reference_amount'], 'currency' => $item['reference_amount'] !== null ? $item['currency'] : null,
                ])->save();
            }
        }, 3);
    }
}
