<?php

namespace App\Modules\Rentals\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Rentals\Application\Events\RentalAmountDue;
use App\Modules\Rentals\Application\RentalLocking;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Domain\Models\RentalExtension;
use App\Modules\Reservations\Application\Actions\RentalCapacity;
use Carbon\CarbonImmutable;

/**
 * RF-05 / RN-14 / C4: prolonga a devolução prevista. Exige a viatura livre no novo período; o preço recalcula-se para
 * o período total com os preços em vigor. Se ficar mais caro, cobra-se o novo total (a diferença); se ficar mais
 * barato (outro escalão), mantém-se o preço anterior e só o gestor aprova o prolongamento.
 */
class ExtendRental
{
    public function __construct(
        private readonly RentalCapacity $capacity,
        private readonly QuotePrice $quotes,
        private readonly RentalLocking $locking,
    ) {}

    public function handle(RentalContract $contract, CarbonImmutable $newReturn, User $by): RentalContract
    {
        $categories = fn () => [(int) RentalContract::query()->withoutGlobalScopes()->whereKey($contract->id)->value('category_id')];

        return $this->locking->run($contract->branch_id, $categories, function (array $locked) use ($contract, $newReturn, $by) {
            $c = RentalContract::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($contract->id);
            if ($c->category_id !== $locked[0]) {
                return null; // trocada entretanto para outra categoria
            }
            RentalRules::assertStatus($c, ContractStatus::Active);

            if ($newReturn->lessThanOrEqualTo($c->expected_return_at) || $newReturn->lessThanOrEqualTo(now())) {
                RentalRules::fail('expected_return_at', 'A nova devolução tem de ser posterior à prevista e a agora.');
            }

            $this->capacity->handle(
                ['branch_id' => $c->branch_id, 'category_id' => $c->category_id, 'vehicle_id' => $c->vehicle_id],
                CarbonImmutable::now(), $newReturn->addMinutes($c->buffer_minutes), null, $c->id,
            );

            $old = (array) $c->quote;
            $target = $this->target($c, $old);
            $new = $this->quotes->handle([
                'branch_id' => $c->branch_id, 'vehicle_id' => $target['vehicle_id'] ?? null, 'model_id' => $target['model_id'] ?? null,
                'category_id' => $target['category_id'] ?? null, 'pickup_at' => CarbonImmutable::parse((string) $old['pickup_at']),
                'return_at' => $newReturn, 'extras' => $c->extrasMap(), 'customer_id' => $c->customer_id, 'manual_discount_bp' => $c->manual_discount_bp,
            ]);
            if ($new['currency'] !== $c->currency) {
                RentalRules::fail('expected_return_at', "O preço actual está em {$new['currency']} e o contrato em {$c->currency}. Contacte a sede.");
            }

            $cheaper = (int) $new['total'] < (int) $old['total'];
            if ($cheaper && ! $by->hasPermissionTo(Permission::RentalsApprove->value)) {
                RentalRules::fail('expected_return_at', 'Com o novo período o preço fica mais baixo: só o gestor pode aprovar este prolongamento.');
            }

            RentalExtension::query()->create([
                'contract_id' => $c->id, 'previous_return_at' => $c->expected_return_at, 'new_return_at' => $newReturn,
                'previous_total' => (int) $old['total'], 'new_total' => $cheaper ? (int) $old['total'] : (int) $new['total'],
                'kept_previous_price' => $cheaper, 'created_by' => $by->id, 'created_at' => now(),
            ]);

            $c->fill(['expected_return_at' => $newReturn, 'quote' => $cheaper ? $old : $new])->save();
            event(RentalAmountDue::for($c));

            activity('rentals')->event('extended')->causedBy($by)->performedOn($c)
                ->withProperties(['new_return_at' => $newReturn->toIso8601String(), 'kept_previous_price' => $cheaper])->log('Contrato prolongado');

            return $c;
        }, 'expected_return_at');
    }

    /**
     * Mesmo alvo de preço da fotografia (viatura, modelo ou categoria).
     *
     * @param  array<string, mixed>  $quote
     * @return array{vehicle_id?: int, model_id?: int, category_id?: int}
     */
    private function target(RentalContract $c, array $quote): array
    {
        $item = (array) ($quote['price_item'] ?? []);

        return match ($item['target_type'] ?? 'category') {
            'vehicle' => ['vehicle_id' => (int) $c->vehicle_id],
            'model' => ['model_id' => (int) $item['target_id'], 'category_id' => $c->reserved_category_id],
            default => ['category_id' => (int) ($item['target_id'] ?? $c->reserved_category_id)],
        };
    }
}
