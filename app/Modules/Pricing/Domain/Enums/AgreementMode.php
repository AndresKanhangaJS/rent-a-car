<?php

namespace App\Modules\Pricing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Spec Preços RF-07: acordo com desconto ou tarifário próprio. */
enum AgreementMode: string
{
    use HasOptions;

    case Discount = 'discount';
    case RatePlan = 'rate_plan';

    public function label(): string
    {
        return match ($this) {
            self::Discount => 'Desconto percentual',
            self::RatePlan => 'Tarifário próprio',
        };
    }
}
