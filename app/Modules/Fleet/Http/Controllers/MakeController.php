<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Application\Actions\SaveVehicleMake;
use App\Modules\Fleet\Application\Actions\SaveVehicleModel;
use App\Modules\Fleet\Domain\Models\VehicleMake;
use App\Modules\Fleet\Domain\Models\VehicleModel;
use App\Modules\Fleet\Http\Requests\MakeRequest;
use App\Modules\Fleet\Http\Requests\ModelRequest;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/** RF-02 / D7: catálogo controlado de marcas e modelos. */
class MakeController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::CatalogManage->value);

        $list = ListQuery::fromRequest($request, ['name'], 'name');

        $makes = $list->applySearch(VehicleMake::query(), ['name'])
            ->with(['models' => fn ($q) => $q->orderBy('name')->select(['id', 'make_id', 'name', 'is_active'])])
            ->orderBy($list->sort, $list->direction)->orderBy('id')
            ->paginate($list->perPage)->withQueryString()
            ->through(fn (VehicleMake $m) => [
                'id' => $m->id, 'name' => $m->name, 'is_active' => $m->is_active,
                'models' => $m->models->map(fn (VehicleModel $md) => ['id' => $md->id, 'name' => $md->name, 'is_active' => $md->is_active])->values(),
            ]);

        return Inertia::render('fleet/makes/index', ['makes' => JsonResource::collection($makes), 'filters' => $list->toArray()]);
    }

    public function store(MakeRequest $request, SaveVehicleMake $save): RedirectResponse
    {
        $make = $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Marca {$make->name} criada."]);

        return back();
    }

    public function update(MakeRequest $request, VehicleMake $make, SaveVehicleMake $save): RedirectResponse
    {
        $save->handle($request->validated(), $make);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Marca actualizada.']);

        return back();
    }

    public function storeModel(ModelRequest $request, VehicleMake $make, SaveVehicleModel $save): RedirectResponse
    {
        $model = $save->handle([...$request->validated(), 'make_id' => $make->id]);
        Inertia::flash('toast', ['type' => 'success', 'message' => "Modelo {$model->name} criado."]);

        return back();
    }

    public function updateModel(ModelRequest $request, VehicleModel $model, SaveVehicleModel $save): RedirectResponse
    {
        $save->handle($request->validated(), $model);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modelo actualizado.']);

        return back();
    }
}
