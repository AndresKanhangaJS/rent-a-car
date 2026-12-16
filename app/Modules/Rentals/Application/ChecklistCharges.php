<?php

namespace App\Modules\Rentals\Application;

use App\Modules\Rentals\Domain\Enums\ChecklistStatus;
use App\Modules\Rentals\Domain\Models\RentalChecklistItem;

/**
 * C27: valor de um item em falta no check-in. Sem valor indicado cobra-se a referência do item; um valor até à referência
 * fica aceite; acima dela, ou sem referência na moeda do contrato, fica «por avaliar» pelo gestor.
 */
class ChecklistCharges
{
    /**
     * @param  array<int|string, array{present: bool, amount?: int|null}>  $marks  por item_id
     * @return array<int, array{present: bool, amount: int|null, status: ChecklistStatus|null}>
     */
    public function resolve(array $marks, string $currency): array
    {
        $items = RentalChecklistItem::query()->whereIn('id', array_map('intval', array_keys($marks)))->get(['id', 'reference_amount', 'currency'])->keyBy('id');
        $result = [];
        foreach ($marks as $itemId => $mark) {
            $itemId = (int) $itemId;
            $amount = isset($mark['amount']) ? (int) $mark['amount'] : null;
            if ($mark['present']) {
                $result[$itemId] = ['present' => true, 'amount' => null, 'status' => null];

                continue;
            }

            $item = $items->get($itemId);
            $reference = $item !== null && $item->reference_amount !== null && $item->currency === $currency ? $item->reference_amount : null;

            $result[$itemId] = match (true) {
                $amount === null && $reference === null => ['present' => false, 'amount' => null, 'status' => null],
                $amount === null => ['present' => false, 'amount' => $reference, 'status' => ChecklistStatus::Accepted],
                $reference !== null && $amount <= $reference => ['present' => false, 'amount' => $amount, 'status' => ChecklistStatus::Accepted],
                $amount === 0 => ['present' => false, 'amount' => null, 'status' => null],
                default => ['present' => false, 'amount' => $amount, 'status' => ChecklistStatus::Pending],
            };
        }

        return $result;
    }
}
