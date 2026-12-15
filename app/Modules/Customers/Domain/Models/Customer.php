<?php

namespace App\Modules\Customers\Domain\Models;

use App\Modules\Customers\Domain\Enums\CustomerStatus;
use App\Modules\Customers\Domain\Enums\CustomerType;
use App\Modules\Organization\Domain\Concerns\BelongsToBranch;
use App\Modules\Organization\Domain\Models\Branch;
use Database\Factories\CustomerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Cliente (particular ou empresa) de uma delegação (D1, RN-09). Nunca é eliminado (RN-07).
 * `status` só muda pelas Actions (bloqueio, desactivação).
 *
 * @property int $id
 * @property int $branch_id
 * @property CustomerType $type
 * @property CustomerStatus $status
 * @property string $name
 * @property string|null $nif
 * @property string|null $nif_normalized
 * @property string|null $email
 * @property string $phone
 * @property string $phone_normalized
 * @property string $address
 * @property string|null $city
 * @property string|null $province
 * @property string $country
 * @property bool $marketing_consent
 * @property Carbon|null $marketing_consent_at
 * @property string|null $notes
 * @property Carbon|null $created_at
 * @property Carbon|null $updated_at
 * @property-read Branch $branch
 * @property-read CustomerIndividual|null $individual
 * @property-read CustomerCompany|null $company
 */
#[Fillable(['branch_id', 'type', 'name', 'nif', 'nif_normalized', 'email', 'phone', 'phone_normalized', 'address', 'city', 'province', 'country', 'marketing_consent', 'marketing_consent_at', 'notes'])]
#[UseFactory(CustomerFactory::class)]
class Customer extends Model
{
    /** @use HasFactory<CustomerFactory> */
    use BelongsToBranch, HasFactory, LogsActivity;

    protected $attributes = ['status' => 'active', 'country' => 'AO', 'marketing_consent' => false];

    protected function casts(): array
    {
        return [
            'type' => CustomerType::class,
            'status' => CustomerStatus::class,
            'marketing_consent' => 'boolean',
            'marketing_consent_at' => 'datetime',
        ];
    }

    public static function normalizeCode(?string $value): ?string
    {
        if ($value === null || trim($value) === '') {
            return null;
        }

        return (string) preg_replace('/[^A-Z0-9]/', '', mb_strtoupper($value));
    }

    public static function normalizePhone(string $value): string
    {
        return (string) preg_replace('/\D/', '', $value);
    }

    public function isIndividual(): bool
    {
        return $this->type === CustomerType::Individual;
    }

    /** @return BelongsTo<Branch, $this> */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    /** @return HasOne<CustomerIndividual, $this> */
    public function individual(): HasOne
    {
        return $this->hasOne(CustomerIndividual::class);
    }

    /** @return HasOne<CustomerCompany, $this> */
    public function company(): HasOne
    {
        return $this->hasOne(CustomerCompany::class);
    }

    /** @return HasMany<Driver, $this> */
    public function drivers(): HasMany
    {
        return $this->hasMany(Driver::class);
    }

    /** @return HasMany<CustomerBlock, $this> */
    public function blocks(): HasMany
    {
        return $this->hasMany(CustomerBlock::class);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()
            ->useLogName('customers')
            ->logOnly(['type', 'status', 'name', 'nif', 'email', 'phone', 'address', 'city', 'province', 'country', 'marketing_consent', 'notes'])
            ->logOnlyDirty()
            ->dontLogEmptyChanges();
    }
}
