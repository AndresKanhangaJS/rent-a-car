<?php

namespace App\Modules\Fleet\Domain\Enums;

enum StatusKind: string
{
    /** Estados fixos com comportamento próprio (códigos em SystemStatus). */
    case System = 'system';
    /** Estados de indisponibilidade configuráveis pela sede (D2). */
    case Unavailable = 'unavailable';
}
