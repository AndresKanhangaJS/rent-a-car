<?php

namespace App\Modules\Customers\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Clientes §6: Activo ↔ Bloqueado; Activo ↔ Inactivo. */
enum CustomerStatus: string
{
    use HasOptions;

    case Active = 'active';
    case Blocked = 'blocked';
    case Inactive = 'inactive';

    public function label(): string
    {
        return match ($this) {
            self::Active => 'Activo',
            self::Blocked => 'Bloqueado',
            self::Inactive => 'Inactivo',
        };
    }
}
