<?php

namespace App\Modules\Pricing\Application\Actions;

use App\Modules\Pricing\Domain\Models\BranchPricingSettings;
use App\Modules\Pricing\Domain\Models\TaxRate;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/**
 * Apuramento final de um contrato (spec Contratos RF-08), a partir da fotografia de preço (QuotePrice).
 * API pública para Rentals: o cálculo de preços e impostos fica em Pricing.
 *
 * - Atraso (C2, Preços P13): tolerância da delegação; dias de atraso ao valor diário da fotografia; horas extra ao
 *   preço horário até ao valor de um dia. Devolução antecipada cobra o período contratado.
 * - Km (Preços RN-07): km/dia × (dias cobrados + dias de atraso); excesso ao preço por km da fotografia.
 * - Encargos (combustível, danos, itens em falta, ajustes): valores na convenção do tarifário (com ou sem imposto),
 *   com o código de imposto do aluguer e a taxa em vigor na data de levantamento (Preços RN-09).
 */
class SettleRental
{
    private const string TZ = 'Africa/Luanda';

    /**
     * @param  array<string, mixed>  $quote  fotografia do contrato
     * @param  list<array{type: string, description: string, amount: int, quantity?: int, unit_amount?: int|null}>  $charges
     * @return array{currency: string, lines: list<array<string, mixed>>, late: array{minutes: int, days: int, hours: int}, km: array{driven: int, included: int|null, excess: int}, subtotal: int, tax_total: int, total: int}
     */
    public function handle(array $quote, int $branchId, CarbonInterface $expectedReturn, CarbonInterface $actualReturn, int $kmDriven, array $charges): array
    {
        try {
            return $this->calculate($quote, $branchId, $expectedReturn, $actualReturn, $kmDriven, $charges);
        } catch (\OverflowException) {
            throw ValidationException::withMessages(['settlement' => 'O valor calculado é demasiado grande. Verifique os valores introduzidos.']);
        }
    }

    /** Tolerância de atraso da delegação (Preços P13), também usada no limite da hora de devolução (Contratos C25). */
    public function graceMinutes(int $branchId): int
    {
        return (int) (BranchPricingSettings::query()->withoutGlobalScopes()->whereKey($branchId)->value('grace_minutes') ?? 0);
    }

    /**
     * @param  array<string, mixed>  $quote
     * @param  list<array{type: string, description: string, amount: int, quantity?: int, unit_amount?: int|null}>  $charges
     * @return array{currency: string, lines: list<array<string, mixed>>, late: array{minutes: int, days: int, hours: int}, km: array{driven: int, included: int|null, excess: int}, subtotal: int, tax_total: int, total: int}
     */
    private function calculate(array $quote, int $branchId, CarbonInterface $expectedReturn, CarbonInterface $actualReturn, int $kmDriven, array $charges): array
    {
        /** @var list<array<string, mixed>> $base */
        $base = array_values((array) ($quote['lines'] ?? []));
        $rentalLines = array_values(array_filter($base, fn (array $l) => ($l['type'] ?? '') === 'rental'));
        $chargeableDays = max(1, (int) ($quote['duration']['chargeable_days'] ?? 1));
        $taxCode = (string) ($quote['late_rates']['tax_code'] ?? $rentalLines[0]['tax_code'] ?? '');
        $includeTax = (bool) ($quote['rate_plan']['prices_include_tax'] ?? true);
        $taxDate = CarbonImmutable::parse((string) $quote['pickup_at'])->setTimezone(self::TZ)->toDateString();

        // Fotografias antigas (sem late_rates): equivalente diário do aluguer contratado, sem preço horário.
        $daily = (int) ($quote['late_rates']['daily'] ?? intdiv(array_sum(array_map(fn (array $l) => (int) $l['amount'], $rentalLines)), $chargeableDays));
        $hourly = isset($quote['late_rates']['hourly']) ? (int) $quote['late_rates']['hourly'] : null;

        $new = [];

        // Atraso.
        $grace = $this->graceMinutes($branchId);
        $lateMinutes = max(0, (int) $expectedReturn->diffInMinutes($actualReturn, false));
        $days = 0;
        $hours = 0;
        if ($lateMinutes > $grace) {
            $days = intdiv($lateMinutes, 1440);
            $remainder = $lateMinutes % 1440;
            $hours = $remainder <= $grace ? 0 : (int) ceil($remainder / 60);
        }
        if ($days > 0) {
            $new[] = self::line('late', 'Atraso: '.$days.($days === 1 ? ' dia' : ' dias'), $days, $daily, Amount::mul($daily, $days), $taxCode);
        }
        if ($hours > 0) {
            $amount = $hourly === null ? $daily : min($daily, Amount::mul($hourly, $hours));
            $new[] = self::line('late', $amount === $daily ? "Atraso: {$hours} h (cobradas como 1 dia)" : "Atraso: {$hours} h", $hours, $hourly, $amount, $taxCode);
        }
        $lateDays = $days + ($hours > 0 ? 1 : 0);

        // Quilometragem.
        $unlimited = (bool) ($quote['mileage']['unlimited'] ?? true);
        $included = null;
        $excess = 0;
        if (! $unlimited) {
            $perDay = (int) ($quote['mileage']['km_per_day'] ?? intdiv((int) ($quote['mileage']['included_km'] ?? 0), $chargeableDays));
            $included = Amount::mul($perDay, $chargeableDays + $lateDays);
            $excess = max(0, $kmDriven - $included);
            $perKm = (int) ($quote['mileage']['extra_km_amount'] ?? 0);
            if ($excess > 0 && $perKm > 0) {
                $new[] = self::line('km', 'Quilómetros a mais: '.number_format($excess, 0, ',', '.').' km', $excess, $perKm, Amount::mul($excess, $perKm), $taxCode);
            }
        }

        foreach ($charges as $c) {
            $new[] = self::line($c['type'], $c['description'], $c['quantity'] ?? 1, $c['unit_amount'] ?? null, $c['amount'], $taxCode);
        }

        if ($new !== []) {
            $rate = TaxRate::inForce($taxCode, $taxDate)
                ?? throw ValidationException::withMessages(['settlement' => 'Não existe taxa de imposto em vigor para a data de levantamento.']);
            $new = array_map(fn (array $l) => self::tax($l, $rate->rate_bp, $includeTax), $new);
        }

        $lines = [...$base, ...$new];

        return [
            'currency' => (string) $quote['currency'],
            'lines' => $lines,
            'late' => ['minutes' => $lateMinutes, 'days' => $days, 'hours' => $hours],
            'km' => ['driven' => $kmDriven, 'included' => $included, 'excess' => $excess],
            'subtotal' => array_sum(array_map(fn (array $l) => (int) $l['net'], $lines)),
            'tax_total' => array_sum(array_map(fn (array $l) => (int) $l['tax'], $lines)),
            'total' => array_sum(array_map(fn (array $l) => (int) $l['gross'], $lines)),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private static function line(string $type, string $description, int $quantity, ?int $unit, int $amount, string $taxCode): array
    {
        return ['type' => $type, 'description' => $description, 'quantity' => $quantity, 'unit_amount' => $unit, 'amount' => $amount, 'tax_code' => $taxCode, 'extra_id' => null];
    }

    /**
     * @param  array<string, mixed>  $line
     * @return array<string, mixed>
     */
    private static function tax(array $line, int $rateBp, bool $includeTax): array
    {
        $amount = (int) $line['amount'];
        if ($includeTax) {
            $net = Amount::mulDiv($amount, 10_000, 10_000 + $rateBp);
            $gross = $amount;
        } else {
            $net = $amount;
            $gross = $amount + Amount::percent($amount, $rateBp);
        }

        return [...$line, 'tax_rate_bp' => $rateBp, 'net' => $net, 'tax' => $gross - $net, 'gross' => $gross];
    }
}
