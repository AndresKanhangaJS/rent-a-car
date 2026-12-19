<?php

namespace App\Modules\Billing\Application;

use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Models\PendingDocument;
use Illuminate\Support\Facades\DB;

/** RF-16: regista e resolve o que ficou por facturar, com a causa. */
class PendingBook
{
    public function flag(SourceType $type, int $sourceId, int $branchId, string $reference, string $reason): void
    {
        $now = now();
        // upsert pela chave única: sem leitura bloqueante prévia (ADR 003).
        DB::table('billing_pending_documents')->upsert(
            [['source_type' => $type->value, 'source_id' => $sourceId, 'branch_id' => $branchId, 'reference' => $reference,
                'reason' => mb_substr($reason, 0, 255), 'resolved_at' => null, 'created_at' => $now, 'updated_at' => $now]],
            ['source_type', 'source_id'],
            ['reason', 'resolved_at', 'updated_at'],
        );
    }

    public function resolve(SourceType $type, int $sourceId): void
    {
        PendingDocument::query()->withoutGlobalScopes()->where('source_type', $type)->where('source_id', $sourceId)
            ->whereNull('resolved_at')->update(['resolved_at' => now()]);
    }
}
