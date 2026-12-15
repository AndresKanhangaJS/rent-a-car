<?php

namespace App\Modules\Customers\Domain\Models;

use App\Modules\Customers\Domain\Enums\IdDocumentType;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;
use Spatie\Activitylog\Models\Concerns\LogsActivity;
use Spatie\Activitylog\Support\LogOptions;

/**
 * Dados do particular. `branch_id` replica o do cliente para a unicidade do documento por delegação (D3a).
 *
 * @property int $customer_id
 * @property int $branch_id
 * @property Carbon $birth_date
 * @property string $nationality
 * @property IdDocumentType $id_document_type
 * @property string $id_document_number
 * @property string $id_document_number_normalized
 * @property string $id_document_country
 * @property Carbon|null $id_document_expires_on
 * @property-read Customer $customer
 */
#[Fillable(['customer_id', 'branch_id', 'birth_date', 'nationality', 'id_document_type', 'id_document_number', 'id_document_number_normalized', 'id_document_country', 'id_document_expires_on'])]
class CustomerIndividual extends Model
{
    use LogsActivity;

    public $timestamps = false;

    public $incrementing = false;

    protected $primaryKey = 'customer_id';

    protected function casts(): array
    {
        return [
            'birth_date' => 'date',
            'id_document_type' => IdDocumentType::class,
            'id_document_expires_on' => 'date',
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
            ->logOnly(['birth_date', 'nationality', 'id_document_type', 'id_document_number', 'id_document_country', 'id_document_expires_on'])
            ->logOnlyDirty()->dontLogEmptyChanges();
    }
}
