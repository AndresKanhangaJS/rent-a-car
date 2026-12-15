<?php

namespace App\Modules\Reservations\Http\Controllers;

use App\Models\User;
use App\Modules\Identity\Application\ActiveBranch;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Http\Request;

/** Páginas que trabalham sobre uma delegação (?branch=), por defeito a activa do utilizador. */
trait ResolvesReservationBranch
{
    /**
     * @return array{0: int, 1: list<array{value: string, label: string}>}
     */
    protected function branchContext(Request $request): array
    {
        /** @var User $user */
        $user = $request->user();
        $access = app(BranchAccess::class);
        $branches = $access->selectableBranches($user);
        $requested = $request->integer('branch');

        $active = app(ActiveBranch::class)->get($user);
        $id = $requested > 0 ? $requested : ($active !== null ? $active->id : ($branches->first()->id ?? 0));
        abort_if($id > 0 && ! $access->canAccess($user, $id), 403);

        return [$id, array_values($branches->map(fn (Branch $b) => ['value' => (string) $b->id, 'label' => $b->name])->all())];
    }
}
