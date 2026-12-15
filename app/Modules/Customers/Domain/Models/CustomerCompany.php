<?php

namespace App\Modules\Customers\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * @property int $customer_id
 * @property string|null $trade_name
 * @property string $contact_name
 * @property string|null $contact_phone
 * @property string|null $contact_email
 * @property-read Customer $customer
 */
#[Fillable(['customer_id', 'trade_name', 'contact_name', 'contact_phone', 'contact_email'])]
class CustomerCompany extends Model
{
    use LogsActivity;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'customer_id';

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('customers')
            ->logOnly(['trade_name', 'contact_name', 'contact_phone', 'contact_email'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
