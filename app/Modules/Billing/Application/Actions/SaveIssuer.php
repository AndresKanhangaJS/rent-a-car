<?php

namespace App\Modules\Billing\Application\Actions;

use App\Models\User;
use App\Modules\Billing\Domain\Models\Issuer;

/** RF-01 / F1: dados fiscais do emitente (uma linha). Os documentos já emitidos guardam a cópia antiga (RN-03). */
class SaveIssuer
{
    /** @param array<string, mixed> $data */
    public function handle(array $data, User $by): Issuer
    {
        $issuer = Issuer::current() ?? new Issuer;
        $issuer->fill([...$data, 'updated_by' => $by->id])->save();

        return $issuer;
    }
}
