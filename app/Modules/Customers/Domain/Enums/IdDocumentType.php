<?php

namespace App\Modules\Customers\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

enum IdDocumentType: string
{
    use HasOptions;

    case IdentityCard = 'bi';
    case Passport = 'passport';
    case ResidenceCard = 'residence_card';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::IdentityCard => 'Bilhete de Identidade',
            self::Passport => 'Passaporte',
            self::ResidenceCard => 'Cartão de residente',
            self::Other => 'Outro',
        };
    }
}
