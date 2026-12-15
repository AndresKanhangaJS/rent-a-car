<?php

namespace App\Modules\Customers\Application;

use Carbon\CarbonInterface;

/** RF-05 / CA-06: documento expirado ou a expirar em 30 dias (datas sem hora, calendário de Luanda). */
final class DocumentExpiry
{
    public const string EXPIRED = 'expired';

    public const string EXPIRING = 'expiring';

    public const int WARNING_DAYS = 30;

    public static function state(?CarbonInterface $expiresOn): ?string
    {
        if ($expiresOn === null) {
            return null;
        }

        $today = now('Africa/Luanda')->toDateString();
        $date = $expiresOn->toDateString();

        return match (true) {
            $date < $today => self::EXPIRED,
            $date <= now('Africa/Luanda')->addDays(self::WARNING_DAYS)->toDateString() => self::EXPIRING,
            default => null,
        };
    }
}
