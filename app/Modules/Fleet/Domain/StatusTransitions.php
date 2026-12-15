<?php

namespace App\Modules\Fleet\Domain;

use App\Modules\Fleet\Domain\Enums\SystemStatus;
use App\Modules\Fleet\Domain\Models\VehicleStatus;

/**
 * Transições MANUAIS permitidas (spec Frota §6, RN-04, RN-08):
 * Disponível ↔ indisponibilidade, indisponibilidade ↔ indisponibilidade,
 * Disponível/indisponibilidade → Abatida. "Alugada" e "Em transferência" só pelos fluxos próprios;
 * "Abatida" é final.
 */
final class StatusTransitions
{
    public static function allowsManual(VehicleStatus $from, VehicleStatus $to): bool
    {
        if ($from->id === $to->id || ! $to->is_active) {
            return false;
        }

        $fromIsEditable = $from->isSystem(SystemStatus::Available) || $from->isUnavailable();

        if (! $fromIsEditable) {
            return false; // Alugada, Em transferência, Abatida
        }

        return $to->isSystem(SystemStatus::Available)
            || $to->isUnavailable()
            || $to->isSystem(SystemStatus::Retired);
    }

    public static function requiresReason(VehicleStatus $to): bool
    {
        return $to->requires_reason || $to->isSystem(SystemStatus::Retired);
    }
}
