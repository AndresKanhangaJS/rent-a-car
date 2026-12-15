<?php

namespace App\Modules\Fleet\Domain\Enums;

/** Códigos fixos dos estados de sistema (linhas criadas pela migration; nunca renomeados). */
enum SystemStatus: string
{
    case Available = 'available';
    case Rented = 'rented';
    case InTransfer = 'in_transfer';
    case Retired = 'retired';
}
