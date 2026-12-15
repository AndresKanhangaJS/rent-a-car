<?php

namespace App\Modules\Customers\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Customers\Application\Actions\SaveDriver;
use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;
use App\Modules\Customers\Http\Requests\DriverRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

class DriverController extends Controller
{
    public function store(DriverRequest $request, Customer $customer, SaveDriver $save): RedirectResponse
    {
        $save->handle($customer, $request->validated());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Condutor adicionado.']);

        return back();
    }

    public function update(DriverRequest $request, Customer $customer, Driver $driver, SaveDriver $save): RedirectResponse
    {
        abort_unless($driver->customer_id === $customer->id, 404);

        $save->handle($customer, $request->validated(), $driver);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Condutor actualizado.']);

        return back();
    }
}
