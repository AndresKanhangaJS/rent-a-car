<?php

namespace App\Modules\Reservations\Domain\Models;

use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Model;

/**
 * Desconto manual máximo por papel (R8, RF-14). Papel sem linha = 0.
 * Chave textual: a auditoria é feita em SaveDiscountLimits (activity_log usa subject_id numérico).
 *
 * @property string $role
 * @property int $max_bp
 */
#[Fillable(['role', 'max_bp'])]
class ReservationDiscountLimit extends Model
{
    protected $primaryKey = 'role';

    protected $keyType = 'string';

    public $incrementing = false;

    protected function casts(): array
    {
        return ['max_bp' => 'integer'];
    }

    public static function maxFor(?string $role): int
    {
        return $role === null ? 0 : (int) (self::query()->whereKey($role)->value('max_bp') ?? 0);
    }
}
