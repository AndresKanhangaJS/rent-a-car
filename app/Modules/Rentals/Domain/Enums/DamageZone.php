<?php

namespace App\Modules\Rentals\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Zona da viatura (C3, lista fixa). */
enum DamageZone: string
{
    use HasOptions;

    case Front = 'front';
    case Rear = 'rear';
    case Left = 'left';
    case Right = 'right';
    case Roof = 'roof';
    case Glass = 'glass';
    case Wheels = 'wheels';
    case Interior = 'interior';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::Front => 'Frente',
            self::Rear => 'Traseira',
            self::Left => 'Lateral esquerda',
            self::Right => 'Lateral direita',
            self::Roof => 'Tejadilho',
            self::Glass => 'Vidros e espelhos',
            self::Wheels => 'Rodas e pneus',
            self::Interior => 'Interior',
            self::Other => 'Outra',
        };
    }
}
