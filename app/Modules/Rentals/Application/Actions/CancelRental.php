<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use Illuminate\Support\Facades\DB;

/** RF-10: cancela um contrato aberto (antes da entrega). A reserva, se existir, continua confirmada. */
class CancelRental
{
    public function handle(RentalContract $contract, string $reason, User $by): RentalContract
    {
        return DB::transaction(function () use ($contract, $reason, $by) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            RentalRules::assertStatus($c, ContractStatus::Open);
            $c->fill(['status' => ContractStatus::Cancelled, 'cancelled_at' => now(), 'cancelled_by' => $by->id, 'cancel_reason' => trim($reason)])->save();

            return $c;
        }, 3);
    }
}
