<?php

namespace App\Modules\Customers\Domain\Models;

use Database\Factories\DriverFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Condutor de um cliente (D4). Idade mínima 18 anos (D5, RN-10).
 *
 * @property int $id
 * @property int $customer_id
 * @property string $full_name
 * @property Carbon $birth_date
 * @property string $licence_number
 * @property string $licence_country
 * @property Carbon $licence_issued_on
 * @property Carbon $licence_expires_on
 * @property string|null $licence_categories
 * @property bool $is_primary
 * @property bool $is_active
 * @property-read Customer $customer
 */
#[Fillable(['customer_id', 'full_name', 'birth_date', 'licence_number', 'licence_country', 'licence_issued_on', 'licence_expires_on', 'licence_categories', 'is_primary', 'is_active'])]
#[UseFactory(DriverFactory::class)]
class Driver extends Model
{
    /** @use HasFactory<DriverFactory> */
    use HasFactory, LogsActivity;

    public const int MINIMUM_AGE = 18;

    protected $attributes = ['is_primary' => false, 'is_active' => true];

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'licence_issued_on' => 'date',
            'licence_expires_on' => 'date',
            'is_primary' => 'boolean',
            'is_active' => 'boolean',
        ];
    }

    /** @return BelongsTo<Customer, $this> */
    public function customer(): BelongsTo
    {
        return $this->belongsTo(Customer::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('customers')
            ->logOnly(['full_name', 'birth_date', 'licence_number', 'licence_country', 'licence_issued_on', 'licence_expires_on', 'licence_categories', 'is_primary', 'is_active'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
