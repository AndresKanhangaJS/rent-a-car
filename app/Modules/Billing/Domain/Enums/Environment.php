<?php

namespace App\Modules\Billing\Domain\Enums;

/** F13: homologação (testes da AGT) ou produção. Produção exige `billing.agt_enabled` (ADR 007). */
enum Environment: string
{
    case Homologation = 'homologation';
    case Production = 'production';

    public static function current(): self
    {
        return self::tryFrom((string) config('billing.environment')) ?? self::Homologation;
    }

    public function label(): string
    {
        return match ($this) {
            self::Homologation => 'Homologação (testes)',
            self::Production => 'Produção',
        };
    }
}
