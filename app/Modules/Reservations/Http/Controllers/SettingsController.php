<?php

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Pricing\Application\Actions\BranchExtras;
use App\Modules\Reservations\Application\Actions\SaveDiscountLimits;
use App\Modules\Reservations\Application\Actions\SaveReservationSettings;
use App\Modules\Reservations\Domain\Enums\FeeType;
use App\Modules\Reservations\Domain\Models\BranchReservationSettings;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Domain\Models\ReservationDiscountLimit;
use App\Modules\Reservations\Http\Requests\DiscountLimitsRequest;
use App\Modules\Reservations\Http\Requests\ReservationSettingsRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** RF-13 (delegação) e RF-14 (limites de desconto por papel). */
class SettingsController extends Controller
{
    use ResolvesReservationBranch;

    public function edit(Request $request, BranchExtras $extras): Response
    {
        /** @var User $user */
        $user = $request->user();
        [$branchId, $branches] = $this->branchContext($request);
        $canBranch = $branchId > 0 && $user->can('manageSettings', [Reservation::class, $branchId]);
        $canLimits = $user->can('manageDiscountLimits', Reservation::class);
        abort_unless($canBranch || $canLimits, 403);

        $s = BranchReservationSettings::forBranch($branchId);
        $decimals = $extras->decimals();
        $limits = ReservationDiscountLimit::query()->pluck('max_bp', 'role');

        return Inertia::render('reservations/settings', [
            'filters' => ['branch' => (string) $branchId],
            'branches' => $branches,
            'settings' => $canBranch ? [
                'buffer_minutes' => $s->buffer_minutes, 'pending_hold_minutes' => $s->pending_hold_minutes,
                'min_advance_minutes' => $s->min_advance_minutes, 'max_advance_days' => $s->max_advance_days,
                'no_show_after_minutes' => $s->no_show_after_minutes, 'free_cancellation_hours' => $s->free_cancellation_hours,
                'cancellation_fee_type' => $s->cancellation_fee_type->value, 'cancellation_fee_bp' => $s->cancellation_fee_bp,
                'cancellation_fee_amount' => $s->cancellation_fee_amount, 'no_show_fee_type' => $s->no_show_fee_type->value,
                'no_show_fee_bp' => $s->no_show_fee_bp, 'no_show_fee_amount' => $s->no_show_fee_amount,
                'fee_currency' => $s->fee_currency, 'requires_prepayment_default' => $s->requires_prepayment_default,
                'one_way_extra_id' => $s->one_way_extra_id,
            ] : null,
            'options' => [
                'feeTypes' => FeeType::options(),
                'currencies' => $extras->currencies(),
                'extras' => array_map(fn (array $e) => ['value' => (string) $e['id'], 'label' => $e['name']], $branchId > 0 ? $extras->handle($branchId) : []),
                'decimals' => $decimals,
            ],
            'limits' => $canLimits ? array_map(fn (Role $r) => [
                'role' => $r->value, 'label' => $r->label(), 'max_bp' => (int) ($limits[$r->value] ?? 0),
            ], Role::cases()) : null,
        ]);
    }

    public function update(ReservationSettingsRequest $request, SaveReservationSettings $save): RedirectResponse
    {
        $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Configuração de reservas guardada.']);

        return back();
    }

    public function limits(DiscountLimitsRequest $request, SaveDiscountLimits $save): RedirectResponse
    {
        $save->handle($request->limits());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Limites de desconto guardados.']);

        return back();
    }
}
