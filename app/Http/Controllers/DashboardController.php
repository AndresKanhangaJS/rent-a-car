<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Modules\Fleet\Application\Actions\FleetSummary;
use App\Modules\Fleet\Domain\Models\Vehicle;
use App\Modules\Identity\Application\ActiveBranch;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** Painel: compõe resumos expostos pelas Actions públicas dos módulos (RF-12 Administração, RF-13 Frota). */
class DashboardController extends Controller
{
    public function __invoke(Request $request, ActiveBranch $activeBranch, FleetSummary $fleet): Response
    {
        /** @var User $user */
        $user = $request->user();
        $branch = $activeBranch->get($user);

        return Inertia::render('dashboard', [
            'fleet' => $user->can('viewAny', Vehicle::class) ? $fleet->handle($branch?->id) : null,
            'branchName' => $branch?->name,
        ]);
    }
}
