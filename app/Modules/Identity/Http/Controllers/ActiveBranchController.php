<?php

namespace App\Modules\Identity\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Identity\Application\ActiveBranch;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class ActiveBranchController extends Controller
{
    public function update(Request $request, ActiveBranch $activeBranch): RedirectResponse
    {
        $validated = $request->validate(['branch_id' => ['nullable', 'integer']]);

        abort_unless($activeBranch->set($request->user(), $validated['branch_id'] ?? null), 403);

        return back();
    }
}
