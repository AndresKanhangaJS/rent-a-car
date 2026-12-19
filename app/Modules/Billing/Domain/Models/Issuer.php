<?php

namespace App\Modules\Billing\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Model;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Emitente (F1): uma só linha, gerida pela sede. Cada documento guarda uma cópia (RN-03).
 *
 * @property int $id
 * @property string $nif
 * @property string $name
 * @property string $address
 * @property string $city
 * @property string|null $province
 * @property string $country
 * @property string $vat_regime
 * @property string $software_name
 * @property string $software_version
 * @property string|null $certificate_number
 * @property int|null $updated_by
 */
#[Table('billing_issuer')]
#[Fillable(['nif', 'name', 'address', 'city', 'province', 'country', 'vat_regime', 'software_name', 'software_version', 'certificate_number', 'updated_by'])]
class Issuer extends Model
{
    use LogsActivity;

    public static function current(): ?self
    {
        return self::query()->orderBy('id')->first();
    }

    /** @return array<string, string|null> */
    public function snapshot(): array
    {
        return $this->only(['nif', 'name', 'address', 'city', 'province', 'country', 'vat_regime', 'software_name', 'software_version', 'certificate_number']);
    }

    public function getActivitylogOptions(): LogOptions
    {
        return LogOptions::defaults()->useLogName('billing')->logFillable()->logOnlyDirty()->dontLogEmptyChanges();
    }
}
