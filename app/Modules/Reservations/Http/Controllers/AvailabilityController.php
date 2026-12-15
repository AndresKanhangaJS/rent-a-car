<?php

namespace App\Modules\Reservations\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Application\Actions\ReservableFleet;
use App\Modules\Reservations\Application\Actions\ReservationAvailability;
use App\Modules\Reservations\Domain\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** RF-12: mapa categorias × dias da delegação. */
class AvailabilityController extends Controller
{
    use ResolvesReservationBranch;

    private const int DAYS = 14;

    public function index(Request $request, ReservableFleet $fleet, ReservationAvailability $availability): Response
    {
        Gate::authorize('viewAny', Reservation::class);
        [$branchId, $branches] = $this->branchContext($request);

        $from = ReservationController::date($request->string('from')->toString());
        $start = $from !== ''
            ? CarbonImmutable::parse($from, 'Africa/Luanda')
            : CarbonImmutable::now('Africa/Luanda')->startOfDay();

        $categories = $branchId > 0 ? $fleet->options($branchId)['categories'] : [];
        $map = $branchId > 0 ? $availability->map($branchId, array_map(fn (array $c) => (int) $c['value'], $categories), $start, self::DAYS) : [];

        return Inertia::render('reservations/availability', [
            'filters' => ['branch' => (string) $branchId, 'from' => $start->toDateString()],
            'branches' => $branches,
            'rows' => array_map(fn (array $c) => ['category' => $c['label'], 'days' => $map[(int) $c['value']] ?? []], $categories),
        ]);
    }
}
