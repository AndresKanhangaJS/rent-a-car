<?php

namespace App\Modules\Shared\Domain\Models;

use App\Models\User;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Carbon;

/**
 * Importação de ficheiro (ADR 009).
 *
 * @property int $id
 * @property string $type
 * @property string $status pending | processing | failed | completed
 * @property string $original_name
 * @property string $path
 * @property int $rows_total
 * @property int $rows_imported
 * @property list<array{line: int, column: string, message: string}>|null $errors
 * @property int $user_id
 * @property Carbon|null $finished_at
 * @property Carbon|null $created_at
 * @property-read User $user
 */
#[Fillable(['type', 'status', 'original_name', 'path', 'rows_total', 'rows_imported', 'errors', 'user_id', 'finished_at'])]
class Import extends Model
{
    public const int MAX_ROWS = 5000;

    public const int MAX_ERRORS = 500;

    protected function casts(): array
    {
        return [
            'errors' => 'array',
            'rows_total' => 'integer',
            'rows_imported' => 'integer',
            'finished_at' => 'datetime',
        ];
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
