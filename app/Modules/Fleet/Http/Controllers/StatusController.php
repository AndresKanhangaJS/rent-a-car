<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Application\Actions\SaveVehicleStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatus;
use App\Modules\Fleet\Http\Requests\StatusRequest;
use App\Modules\Fleet\Http\Resources\VehicleStatusResource;
use App\Modules\Identity\Domain\Enums\Permission;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** RF-03 / D2: estados de indisponibilidade configuráveis. */
class StatusController extends Controller
{
    public function index(): Response
    {
        Gate::authorize(Permission::StatusesManage->value);

        $statuses = VehicleStatus::query()
            ->withCount(['vehicles' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy('sort_order')->get();

        return Inertia::render('fleet/statuses/index', [
            'statuses' => VehicleStatusResource::collection($statuses),
        ]);
    }

    public function store(StatusRequest $request, SaveVehicleStatus $save): RedirectResponse
    {
        $status = $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Estado «{$status->name}» criado."]);

        return back();
    }

    public function update(StatusRequest $request, VehicleStatus $status, SaveVehicleStatus $save): RedirectResponse
    {
        $save->handle($request->validated(), $status);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Estado actualizado.']);

        return back();
    }
}
