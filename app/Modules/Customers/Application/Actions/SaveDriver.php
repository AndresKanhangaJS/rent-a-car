<?php

namespace App\Modules\Customers\Application\Actions;

use App\Modules\Customers\Domain\Models\Customer;
use App\Modules\Customers\Domain\Models\Driver;
use Illuminate\Support\Facades\DB;

/** RF-04: condutores do cliente. Só um condutor principal por cliente. */
class SaveDriver
{
    /**
     * @param  array<string, mixed>  $data  validado (DriverRequest)
     */
    public function handle(Customer $customer, array $data, ?Driver $driver = null): Driver
    {
        return DB::transaction(function () use ($customer, $data, $driver) {
            $driver ??= new Driver(['customer_id' => $customer->id]);
            $driver->fill($data);

            if ($driver->is_primary) {
                $driver->is_active = true;
                $customer->drivers()->where('is_primary', true)->when($driver->exists, fn ($q) => $q->whereKeyNot($driver->id))
                    ->get()->each(fn (Driver $d) => $d->update(['is_primary' => false]));
            }

            $driver->save();

            return $driver;
        });
    }
}
