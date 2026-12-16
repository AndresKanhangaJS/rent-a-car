<?php

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Reservations\Application\Actions\AssignVehicle;
use App\Modules\Reservations\Application\Actions\CancelReservation;
use App\Modules\Reservations\Application\Actions\ConfirmReservation;
use App\Modules\Reservations\Application\Actions\MarkNoShow;
use App\Modules\Reservations\Domain\Models\Reservation;
use App\Modules\Reservations\Http\Requests\AssignVehicleRequest;
use App\Modules\Reservations\Http\Requests\CancelReservationRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/** RF-04, RF-06, RF-07, RF-08. */
class ReservationActionController extends Controller
{
    public function confirm(Request $request, Reservation $reservation, ConfirmReservation $confirm): RedirectResponse
    {
        Gate::authorize('update', $reservation);
        /** @var User $user */
        $user = $request->user();
        $warnings = $confirm->handle($reservation, $user);

        Inertia::flash('toast', $warnings === []
            ? ['type' => 'success', 'message' => "Reserva {$reservation->number} confirmada."]
            : ['type' => 'warning', 'message' => "Reserva {$reservation->number} confirmada. Avisos: ".implode(' ', $warnings)]);

        return back();
    }

    public function vehicle(AssignVehicleRequest $request, Reservation $reservation, AssignVehicle $assign): RedirectResponse
    {
        $vehicleId = $request->validated('vehicle_id');
        $assign->handle($reservation, $vehicleId === null ? null : (int) $vehicleId);
        Inertia::flash('toast', ['type' => 'success', 'message' => $vehicleId === null ? 'Viatura retirada da reserva.' : 'Viatura atribuída.']);

        return back();
    }

    public function cancel(CancelReservationRequest $request, Reservation $reservation, CancelReservation $cancel): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $cancel->handle($reservation, (string) $request->validated('reason'), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Reserva {$reservation->number} cancelada."]);

        return back();
    }

    public function noShow(Request $request, Reservation $reservation, MarkNoShow $noShow): RedirectResponse
    {
        Gate::authorize('cancel', $reservation);
        /** @var User $user */
        $user = $request->user();
        $noShow->handle($reservation, $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Não comparência registada.']);

        return back();
    }
}
