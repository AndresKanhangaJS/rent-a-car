<?php

namespace App\Modules\Pricing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Preços P1: alvo de um item de preço. */
enum TargetType: string
{
    use HasOptions;

    case Category = 'category';
    case Model = 'model';
    case Vehicle = 'vehicle';

    public function label(): string
    {
        return match ($this) {
            self::Category => 'Categoria',
            self::Model => 'Modelo',
            self::Vehicle => 'Viatura',
        };
    }
}
