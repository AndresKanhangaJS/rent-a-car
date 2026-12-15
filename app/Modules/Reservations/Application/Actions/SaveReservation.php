<?php

namespace App\Modules\Reservations\Application\Actions;

use App\Models\User;
use App\Modules\Reservations\Application\CustomerNotifier;
use App\Modules\Reservations\Application\ReservationGuard;
use App\Modules\Reservations\Application\ReservationNumber;
use App\Modules\Reservations\Application\ReservationPricing;
use App\Modules\Reservations\Application\ReservationRules;
use App\Modules\Reservations\Domain\Enums\ReservationStatus;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Notifications\ReservationNotice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * RF-01, RF-03, RF-05: cria (pendente ou confirmada) ou altera uma reserva.
 * Em transacção com bloqueio por delegação e categoria (ADR 003); disponibilidade e preço revalidados dentro do bloqueio.
 */
class SaveReservation
{
    /** Campos que, numa reserva confirmada, obrigam a recalcular o preço (RN-11). */
    private const array PRICE_FIELDS = ['pickup_at', 'return_at', 'return_branch_id', 'category_id', 'model_id', 'vehicle_id', 'extras', 'manual_discount_bp'];

    /** Campos que mudam a ocupação. */
    private const array OCCUPANCY_FIELDS = ['pickup_at', 'return_at', 'category_id', 'model_id', 'vehicle_id'];

    public function __construct(
        private readonly ReservationGuard $guard,
        private readonly ReservationRules $rules,
        private readonly ReservationPricing $pricing,
        private readonly ReservationNumber $numbers,
        private readonly CustomerNotifier $notifier,
    ) {}

    /**
     * @param  array<string, mixed>  $data  validado; datas na hora de Luanda
     * @return array{0: Reservation, 1: list<string>} reserva e avisos
     */
    public function handle(array $data, User $by, ?Reservation $reservation = null, bool $confirm = false): array
    {
        $creating = $reservation === null;
        $branchId = $creating ? (int) $data['branch_id'] : $reservation->branch_id;
        $customerId = $creating ? (int) $data['customer_id'] : $reservation->customer_id;
        $settings = BranchReservationSettings::forBranch($branchId);

        $attributes = [
            'driver_id' => self::id($data['driver_id'] ?? null),
            'return_branch_id' => (int) $data['return_branch_id'],
            'category_id' => (int) $data['category_id'],
            'model_id' => self::id($data['model_id'] ?? null),
            'vehicle_id' => self::id($data['vehicle_id'] ?? null),
            'pickup_at' => CarbonImmutable::parse((string) $data['pickup_at'], 'Africa/Luanda')->utc(),
            'return_at' => CarbonImmutable::parse((string) $data['return_at'], 'Africa/Luanda')->utc(),
            'extras' => self::extras($data['extras'] ?? []),
            'manual_discount_bp' => (int) ($data['manual_discount_bp'] ?? 0),
            'discount_reason' => ($data['manual_discount_bp'] ?? 0) > 0 ? ($data['discount_reason'] ?? null) : null,
            'requires_prepayment' => (bool) ($data['requires_prepayment'] ?? $settings->requires_prepayment_default),
            'notes' => $data['notes'] ?? null,
        ];

        if (! $creating) {
            self::assertOpen($reservation);
        }

        if ($creating || ! $attributes['pickup_at']->equalTo($reservation->pickup_at)) {
            $this->rules->assertTiming($settings, $attributes['pickup_at'], $attributes['return_at']);
        } elseif ($attributes['return_at']->lessThanOrEqualTo($attributes['pickup_at'])) {
            ReservationRules::fail('return_at', 'A devolução tem de ser posterior ao levantamento.');
        }

        // RN-14 (repetido dentro do bloqueio, contra a linha actual).
        if ($creating ? $attributes['manual_discount_bp'] > 0 : $attributes['manual_discount_bp'] !== $reservation->manual_discount_bp) {
            $this->rules->assertDiscount($by, $attributes['manual_discount_bp']);
        }

        $warnings = $this->rules->assertCustomer($branchId, $customerId, $attributes['driver_id'], $confirm);

        if ($attributes['return_branch_id'] !== $branchId && $settings->one_way_extra_id !== null
            && ! array_key_exists($settings->one_way_extra_id, $attributes['extras'])) {
            $warnings[] = 'Devolução noutra delegação sem o extra correspondente.';
        }

        $notify = null;

        $saved = DB::transaction(function () use ($creating, $reservation, $branchId, $customerId, $settings, $attributes, $by, $confirm, &$notify) {
            $this->guard->lock($branchId, array_values(array_filter([$attributes['category_id'], $reservation?->category_id])));

            if (! $creating) {
                $reservation = Reservation::query()->withoutGlobalScopes()->lockForUpdate()->findOrFail($reservation->id);
                self::assertOpen($reservation);
                if ($attributes['manual_discount_bp'] !== $reservation->manual_discount_bp) {
                    $this->rules->assertDiscount($by, $attributes['manual_discount_bp']);
                }
            }

            $model = $reservation ?? new Reservation([
                'branch_id' => $branchId, 'customer_id' => $customerId, 'created_by' => $by->id,
                'status' => $confirm ? ReservationStatus::Confirmed : ReservationStatus::Pending,
            ]);

            $model->fill([
                ...$attributes,
                'buffer_minutes' => $settings->buffer_minutes,
                'blocks_until' => $attributes['return_at']->copy()->addMinutes($settings->buffer_minutes),
            ]);

            if ($creating || $model->isDirty(self::OCCUPANCY_FIELDS) || $model->isDirty('blocks_until')) {
                $this->guard->assertAvailable(
                    ['branch_id' => $branchId, 'category_id' => $model->category_id, 'model_id' => $model->model_id, 'vehicle_id' => $model->vehicle_id],
                    $model->pickup_at, $model->blocks_until, $model->id,
                );
            }

            $priceChanged = $model->isDirty(self::PRICE_FIELDS);
            if ($creating || $priceChanged || $model->status === ReservationStatus::Pending) {
                $this->pricing->apply($model);
            }

            if ($creating) {
                $model->number = $this->numbers->next($branchId);
                if ($confirm) {
                    $model->fill(['confirmed_at' => now(), 'confirmed_by' => $by->id]);
                    $notify = ReservationNotice::CONFIRMED;
                } else {
                    $model->hold_expires_at = $this->rules->holdUntil($settings, $model->pickup_at);
                }
            } elseif ($model->status === ReservationStatus::Confirmed && $priceChanged) {
                $notify = ReservationNotice::CHANGED;
            }

            $model->save();

            return $model;
        }, 3);

        if ($notify !== null) {
            $this->notifier->send($saved, $notify);
        }

        return [$saved, $warnings];
    }

    public static function assertOpen(Reservation $reservation): void
    {
        if (! $reservation->isActive()) {
            ReservationRules::fail('reservation', $reservation->status === ReservationStatus::Pending
                ? 'A reserva expirou. Crie uma nova.'
                : 'Esta reserva já não pode ser alterada.');
        }
    }

    private static function id(mixed $value): ?int
    {
        return $value === null || $value === '' ? null : (int) $value;
    }

    /**
     * @return array<int, int> extra_id => quantidade (sem zeros), ordenado
     */
    private static function extras(mixed $extras): array
    {
        $result = [];
        foreach (is_array($extras) ? $extras : [] as $id => $quantity) {
            if ((int) $quantity > 0) {
                $result[(int) $id] = (int) $quantity;
            }
        }
        ksort($result);

        return $result;
    }
}
