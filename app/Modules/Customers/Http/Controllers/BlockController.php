<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Modules\Customers\Application\Actions\BlockCustomer;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Http\Requests\BlockRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class BlockController extends Controller
{
    public function block(BlockRequest $request, Customer $customer, BlockCustomer $action): RedirectResponse
    {
        return $this->apply($request, $customer, $action, true);
    }

    public function unblock(BlockRequest $request, Customer $customer, BlockCustomer $action): RedirectResponse
    {
        return $this->apply($request, $customer, $action, false);
    }

    private function apply(BlockRequest $request, Customer $customer, BlockCustomer $action, bool $block): RedirectResponse
    {
        /** @var User $user */
        $user = $request->user();
        $action->handle($customer, $block, $request->reason(), $request->string('notes')->toString(), $user);

        Inertia::flash('toast', ['type' => 'success', 'message' => $block ? 'Cliente bloqueado.' : 'Cliente desbloqueado.']);

        return back();
    }
}
