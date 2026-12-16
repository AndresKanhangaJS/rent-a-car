<?php

namespace App\Modules\Reservations\Application;

use App\Models\User;
use App\Modules\Customers\Application\Actions\CustomerDirectory;
use App\Modules\Customers\Application\Actions\CustomerEligibility;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\ReservationDiscountLimit;
use App\Modules\Shared\Domain\Money\Amount;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Validation\ValidationException;

/** Regras de negócio partilhadas pelas Actions de escrita (RN-01, RN-08, RN-09, RN-14). */
class ReservationRules
{
    public function __construct(
        private readonly CustomerDirectory $customers,
        private readonly CustomerEligibility $eligibility,
    ) {}

    /** RN-09: antecedência mínima e máxima da delegação. */
    public function assertTiming(BranchReservationSettings $settings, CarbonInterface $pickup, CarbonInterface $return): void
    {
        if ($return->lessThanOrEqualTo($pickup)) {
            self::fail('return_at', 'A devolução tem de ser posterior ao levantamento.');
        }

        $earliest = now()->addMinutes($settings->min_advance_minutes);
        if ($pickup->lessThan($earliest->copy()->subMinute())) {
            self::fail('pickup_at', $settings->min_advance_minutes > 0
                ? "O levantamento tem de ser pelo menos {$settings->min_advance_minutes} minutos depois de agora."
                : 'O levantamento não pode ser no passado.');
        }
        if ($pickup->greaterThan(now()->addDays($settings->max_advance_days))) {
            self::fail('pickup_at', "Só é possível reservar até {$settings->max_advance_days} dias de antecedência.");
        }
    }

    /**
     * RN-01 / RN-08: cliente da delegação, activo e não bloqueado; condutor activo do cliente.
     * Na confirmação exige elegibilidade completa (documento válido, condutor elegível).
     *
     * @return list<string> avisos
     */
    public function assertCustomer(int $branchId, int $customerId, ?int $driverId, bool $confirming): array
    {
        $profile = $this->customers->profile($customerId);
        if ($profile === null || $profile['branch_id'] !== $branchId) {
            self::fail('customer_id', 'O cliente tem de pertencer à delegação de levantamento.');
        }
        if ($driverId !== null && ! in_array((string) $driverId, array_column($profile['drivers'], 'value'), true)) {
            self::fail('driver_id', 'O condutor não está activo ou é de outro cliente.');
        }

        $result = $this->eligibility->forIds($customerId, $driverId);
        if ($profile['status'] !== 'active') {
            self::fail('customer_id', implode(' ', $result['reasons']) ?: 'Cliente inactivo ou bloqueado.');
        }
        if ($confirming && ! $result['eligible']) {
            self::fail('customer_id', 'O cliente não está elegível: '.implode(' ', $result['reasons']));
        }

        return $result['warnings'];
    }

    /** RN-14: o desconto não pode passar o limite do papel de quem o aplica. */
    public function assertDiscount(User $user, int $bp): void
    {
        $max = ReservationDiscountLimit::maxFor($user->role()?->value);
        if ($bp > $max) {
            self::fail('manual_discount_bp', 'O desconto máximo para o seu perfil é '.self::percent($max).'.');
        }
    }

    /**
     * Prazo da pendente: agora + prazo da delegação, sem passar a hora de levantamento.
     */
    public function holdUntil(BranchReservationSettings $settings, CarbonInterface $pickup): CarbonImmutable
    {
        $until = CarbonImmutable::now()->addMinutes($settings->pending_hold_minutes);

        return $until->greaterThan($pickup) ? CarbonImmutable::instance($pickup) : $until;
    }

    public static function percent(int $bp): string
    {
        return rtrim(rtrim(number_format($bp / 100, 2, ',', ''), '0'), ',').'%';
    }

    public static function fail(string $field, string $message): never
    {
        throw ValidationException::withMessages([$field => $message]);
    }

    /**
     * Valor de uma penalização (RN-15, RN-16).
     *
     * @return array{amount: int, currency: string}|null
     */
    public static function penalty(string $type, ?int $bp, ?int $amount, string $feeCurrency, int $total, string $currency): ?array
    {
        return match ($type) {
            'percent' => ['amount' => Amount::percent($total, (int) $bp), 'currency' => $currency],
            'fixed' => ['amount' => (int) $amount, 'currency' => $feeCurrency],
            default => null,
        };
    }
}
