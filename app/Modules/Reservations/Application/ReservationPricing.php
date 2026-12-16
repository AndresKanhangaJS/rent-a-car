<?php

namespace App\Modules\Reservations\Application;

use App\Modules\Pricing\Application\Actions\QuotePrice;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonInterface;

/** RN-10: preço pelo motor de Preços, alvo mais específico, com acordo do cliente, extras e desconto manual. */
class ReservationPricing
{
    public function __construct(private readonly QuotePrice $quote) {}

    /**
     * @param  array{branch_id: int, customer_id: int, category_id: int, model_id?: int|null, vehicle_id?: int|null, pickup_at: CarbonInterface, return_at: CarbonInterface, extras?: array<int|string, int>, manual_discount_bp?: int}  $input
     * @return array<string, mixed>
     */
    public function quote(array $input): array
    {
        return $this->quote->handle([
            'branch_id' => $input['branch_id'],
            'customer_id' => $input['customer_id'],
            'category_id' => $input['category_id'],
            'model_id' => $input['model_id'] ?? null,
            'vehicle_id' => $input['vehicle_id'] ?? null,
            'pickup_at' => $input['pickup_at'],
            'return_at' => $input['return_at'],
            'extras' => self::extras($input['extras'] ?? []),
            'manual_discount_bp' => (int) ($input['manual_discount_bp'] ?? 0),
        ]);
    }

    /**
     * @param  array<int|string, int>  $extras
     * @return array<int, int>
     */
    private static function extras(array $extras): array
    {
        $result = [];
        foreach ($extras as $id => $quantity) {
            $result[(int) $id] = (int) $quantity;
        }

        return $result;
    }

    /** Recalcula e grava a fotografia do preço na reserva (sem guardar o modelo). */
    public function apply(Reservation $reservation): void
    {
        $quote = $this->quote([
            'branch_id' => $reservation->branch_id,
            'customer_id' => $reservation->customer_id,
            'category_id' => $reservation->category_id,
            'model_id' => $reservation->model_id,
            'vehicle_id' => $reservation->vehicle_id,
            'pickup_at' => $reservation->pickup_at,
            'return_at' => $reservation->return_at,
            'extras' => $reservation->extras,
            'manual_discount_bp' => $reservation->manual_discount_bp,
        ]);

        $reservation->fill([
            'currency' => $quote['currency'],
            'subtotal' => $quote['subtotal'],
            'tax_total' => $quote['tax_total'],
            'total' => $quote['total'],
            'deposit_amount' => $quote['deposit'],
            'quote' => $quote,
            'rate_plan_item_id' => $quote['price_item']['id'],
            'quoted_at' => now(),
        ]);
    }
}
