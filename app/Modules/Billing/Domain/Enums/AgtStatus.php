<?php

namespace App\Modules\Billing\Domain\Enums;

use App\Modules\Shared\Domain\Enums\Concerns\HasOptions;

/** Estado da comunicação à AGT (§6). Sem comunicação ligada fica `not_applicable`; o envio chega no incremento B. */
enum AgtStatus: string
{
    use HasOptions;

    case NotApplicable = 'not_applicable';
    case NotSent = 'not_sent';
    case Sent = 'sent';
    case Valid = 'valid';
    case ValidWithPenalty = 'valid_with_penalty';
    case Rejected = 'rejected';

    public function label(): string
    {
        return match ($this) {
            self::NotApplicable => 'Sem comunicação',
            self::NotSent => 'Por enviar',
            self::Sent => 'Enviado',
            self::Valid => 'Válido',
            self::ValidWithPenalty => 'Válido com penalização',
            self::Rejected => 'Rejeitado',
        };
    }

    /** F6: só se anula o que a AGT ainda não recebeu. */
    public function allowsCancel(): bool
    {
        return $this === self::NotApplicable || $this === self::NotSent;
    }
}
