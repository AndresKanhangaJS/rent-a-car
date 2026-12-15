<?php

namespace App\Modules\Fleet\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Fleet\Application\Actions\SaveVehicleCategory;
use App\Modules\Fleet\Domain\Models\VehicleCategory;
use App\Modules\Fleet\Http\Requests\CategoryRequest;
use App\Modules\Identity\Domain\Enums\Permission;
use App\Modules\Shared\Http\ListQuery;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

class CategoryController extends Controller
{
    public function index(Request $request): Response
    {
        Gate::authorize(Permission::CategoriesManage->value);

        $list = ListQuery::fromRequest($request, ['code', 'name'], 'name');

        $categories = $list->applySearch(VehicleCategory::query(), ['code', 'name', 'acriss_code'])
            ->withCount(['vehicles' => fn ($q) => $q->withoutGlobalScopes()])
            ->orderBy($list->sort, $list->direction)->orderBy('id')
            ->paginate($list->perPage)->withQueryString()
            ->through(fn (VehicleCategory $c) => [
                'id' => $c->id, 'code' => $c->code, 'name' => $c->name, 'acriss_code' => $c->acriss_code,
                'description' => $c->description, 'is_active' => $c->is_active, 'vehicles_count' => $c->vehicles_count,
            ]);

        return Inertia::render('fleet/categories/index', [
            'categories' => JsonResource::collection($categories),
            'filters' => $list->toArray(),
        ]);
    }

    public function store(CategoryRequest $request, SaveVehicleCategory $save): RedirectResponse
    {
        $category = $save->handle($request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => "Categoria {$category->name} criada."]);

        return back();
    }

    public function update(CategoryRequest $request, VehicleCategory $category, SaveVehicleCategory $save): RedirectResponse
    {
        $save->handle($request->validated(), $category);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Categoria actualizada.']);

        return back();
    }
}
