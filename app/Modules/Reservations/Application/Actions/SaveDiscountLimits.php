<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Modules\Reservations\Domain\Models\ReservationDiscountLimit;
use Illuminate\Support\Facades\DB;

/** RF-14: limites de desconto manual por papel (sede). */
class SaveDiscountLimits
{
    /**
     * @param  array<string, int>  $limits  papel => pontos base
     */
    public function handle(array $limits): void
    {
        DB::transaction(function () use ($limits) {
            $old = [];
            $new = [];
            foreach ($limits as $role => $bp) {
                $limit = ReservationDiscountLimit::query()->lockForUpdate()->find($role) ?? new ReservationDiscountLimit(['role' => $role]);
                if (! $limit->exists || $limit->max_bp !== $bp) {
                    $old[$role] = $limit->exists ? $limit->max_bp : null;
                    $new[$role] = $bp;
                    $limit->fill(['max_bp' => $bp])->save();
                }
            }

            if ($new !== []) {
                activity('reservations')->event('discount-limits-updated')
                    ->withProperties(['old' => $old, 'attributes' => $new])->log('Limites de desconto alterados');
            }
        });
    }
}
