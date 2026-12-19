<?php

namespace App\Modules\Rentals\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Rentals\Application\Actions\CancelRental;
use App\Modules\Rentals\Application\Actions\CheckInRental;
use App\Modules\Rentals\Application\Actions\CheckOutRental;
use App\Modules\Rentals\Application\Actions\CloseRental;
use App\Modules\Rentals\Application\Actions\ExtendRental;
use App\Modules\Rentals\Application\Actions\SwapRentalVehicle;
use App\Modules\Rentals\Application\ChecklistCharges;
use App\Modules\Rentals\Application\RentalRules;
use App\Modules\Rentals\Application\RentalSettlement;
use App\Modules\Rentals\Domain\Enums\ContractStatus;
use App\Modules\Rentals\Domain\Models\RentalContract;
use App\Modules\Rentals\Http\Requests\CancelRentalRequest;
use App\Modules\Rentals\Http\Requests\CheckInRequest;
use App\Modules\Rentals\Http\Requests\CheckOutRequest;
use App\Modules\Rentals\Http\Requests\CloseRentalRequest;
use App\Modules\Rentals\Http\Requests\ExtendRentalRequest;
use App\Modules\Rentals\Http\Requests\SwapVehicleRequest;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/** Transições do contrato (§6). Autorização nos FormRequests (Policy). */
class RentalActionController extends Controller
{
    public function checkOut(CheckOutRequest $request, RentalContract $contract, CheckOutRental $checkOut): RedirectResponse
    {
        [$c, $warnings] = $checkOut->handle($contract, $request->validated(), self::user($request));
        RentalController::toast("Viatura entregue. Contrato {$c->number} em curso.", $warnings);

        return to_route('rentals.show', $c);
    }

    public function extend(ExtendRentalRequest $request, RentalContract $contract, ExtendRental $extend): RedirectResponse
    {
        $c = $extend->handle($contract, $request->newReturn(), self::user($request));
        RentalController::toast("Contrato {$c->number} prolongado.");

        return back();
    }

    public function swap(SwapVehicleRequest $request, RentalContract $contract, SwapRentalVehicle $swap): RedirectResponse
    {
        $c = $swap->handle($contract, $request->validated(), self::user($request));
        RentalController::toast("Viatura do contrato {$c->number} trocada.");

        return back();
    }

    public function checkIn(CheckInRequest $request, RentalContract $contract, CheckInRental $checkIn): RedirectResponse
    {
        [$c, $warnings] = $checkIn->handle($contract, $request->validated(), self::user($request));
        RentalController::toast("Viatura recebida. Contrato {$c->number} devolvido.", $warnings);

        return to_route('rentals.show', $c);
    }

    /** Pré-visualização do apuramento no formulário de devolução (sem gravar). */
    public function preview(CheckInRequest $request, RentalContract $contract, RentalSettlement $settlement, ChecklistCharges $charges, CheckInRental $checkIn): JsonResponse
    {
        RentalRules::assertStatus($contract, ContractStatus::Active);
        $data = $request->validated();
        $checklist = $charges->resolve($data['checklist'] ?? [], (string) $contract->currency);

        try {
            $checkIn->assertReturnTime($contract, $data['returned_at'] ?? CarbonImmutable::now(), $data['return_time_reason'] ?? null, self::user($request));
            $result = $settlement->handle($contract, [
                'in_km' => max((int) $data['in_km'], (int) $contract->out_km), 'in_fuel' => (int) $data['in_fuel'],
                'returned_at' => $data['returned_at'] ?? now(), 'checklist' => $checklist,
            ]);
        } catch (ValidationException $e) {
            return response()->json(['settlement' => null, 'warnings' => [], 'errors' => array_map(fn (array $m) => $m[0], $e->errors())]);
        }

        return response()->json([...$result, 'errors' => []]);
    }

    public function close(CloseRentalRequest $request, RentalContract $contract, CloseRental $close): RedirectResponse
    {
        $data = $request->validated();
        [$c, $warnings] = $close->handle($contract, [
            'damages' => $data['damages'] ?? [], 'checklist' => $data['checklist'] ?? [], 'adjustments' => $data['adjustments'] ?? [],
        ], self::user($request), (bool) $data['close']);
        RentalController::toast($c->status === ContractStatus::Closed ? "Contrato {$c->number} fechado." : 'Avaliação guardada.', $warnings);

        return back();
    }

    public function cancel(CancelRentalRequest $request, RentalContract $contract, CancelRental $cancel): RedirectResponse
    {
        $c = $cancel->handle($contract, (string) $request->validated('reason'), self::user($request));
        RentalController::toast("Contrato {$c->number} cancelado.");

        return to_route('rentals.show', $c);
    }

    private static function user(Request $request): User
    {
        /** @var User $user */
        $user = $request->user();

        return $user;
    }
}
