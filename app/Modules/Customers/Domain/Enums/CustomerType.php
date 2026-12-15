<?php

namespace App\Modules\Customers\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum CustomerType: string
{
    use HasOptions;

    case Individual = 'individual';
    case Company = 'company';

    public function label(): string
    {
        return match ($this) {
            self::Individual => 'Particular',
            self::Company => 'Empresa',
        };
    }
}
