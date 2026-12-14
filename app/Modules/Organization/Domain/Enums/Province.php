<?php

namespace App\Modules\Organization\Domain\Enums;

/**
 * Províncias de Angola (divisão político-administrativa de 2024, 21 províncias).
 *
 * A confirmar contra a lista oficial em vigor — ver especificação administration/branches-users-access.
 */
enum Province: string
{
    case Bengo = 'bengo';
    case Benguela = 'benguela';
    case Bie = 'bie';
    case Cabinda = 'cabinda';
    case Cuando = 'cuando';
    case Cubango = 'cubango';
    case CuanzaNorte = 'cuanza-norte';
    case CuanzaSul = 'cuanza-sul';
    case Cunene = 'cunene';
    case Huambo = 'huambo';
    case Huila = 'huila';
    case IcoloEBengo = 'icolo-e-bengo';
    case Luanda = 'luanda';
    case LundaNorte = 'lunda-norte';
    case LundaSul = 'lunda-sul';
    case Malanje = 'malanje';
    case Moxico = 'moxico';
    case MoxicoLeste = 'moxico-leste';
    case Namibe = 'namibe';
    case Uige = 'uige';
    case Zaire = 'zaire';

    public function label(): string
    {
        return match ($this) {
            self::Bengo => 'Bengo',
            self::Benguela => 'Benguela',
            self::Bie => 'Bié',
            self::Cabinda => 'Cabinda',
            self::Cuando => 'Cuando',
            self::Cubango => 'Cubango',
            self::CuanzaNorte => 'Cuanza Norte',
            self::CuanzaSul => 'Cuanza Sul',
            self::Cunene => 'Cunene',
            self::Huambo => 'Huambo',
            self::Huila => 'Huíla',
            self::IcoloEBengo => 'Icolo e Bengo',
            self::Luanda => 'Luanda',
            self::LundaNorte => 'Lunda Norte',
            self::LundaSul => 'Lunda Sul',
            self::Malanje => 'Malanje',
            self::Moxico => 'Moxico',
            self::MoxicoLeste => 'Moxico Leste',
            self::Namibe => 'Namibe',
            self::Uige => 'Uíge',
            self::Zaire => 'Zaire',
        };
    }

    /**
     * @return list<array{value: string, label: string}>
     */
    public static function options(): array
    {
        return array_map(
            fn (self $province) => ['value' => $province->value, 'label' => $province->label()],
            self::cases(),
        );
    }
}
