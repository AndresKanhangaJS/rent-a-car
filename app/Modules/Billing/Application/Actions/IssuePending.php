<?php

namespace App\Modules\Billing\Application\Actions;

use App\Models\User;
use App\Modules\Billing\Domain\Enums\SourceType;
use App\Modules\Billing\Domain\Exceptions\CannotIssue;
use App\Modules\Billing\Domain\Models\Document;
use App\Modules\Billing\Domain\Models\PendingDocument;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/** RF-16: emitir o que ficou pendente depois de corrigida a causa (série, NIF, emitente...). */
class IssuePending
{
    public function __construct(
        private readonly IssueContractInvoice $invoices,
        private readonly IssueReceipt $receipts,
    ) {}

    public function handle(PendingDocument $pending, User $by): ?Document
    {
        return DB::transaction(function () use ($pending, $by) {
            // Sem bloquear o pendente primeiro: a emissão bloqueia a conta e a série pela ordem do ADR 003.
            $p = PendingDocument::query()->withoutGlobalScopes()->findOrFail($pending->id);
            if ($p->resolved_at !== null) {
                throw ValidationException::withMessages(['pending' => 'Este documento já foi emitido.']);
            }

            try {
                $document = match ($p->source_type) {
                    SourceType::Contract => $this->invoices->issue($p->source_id, $p->branch_id, $by->id),
                    SourceType::PaymentEntry => $this->receipts->retry($p->source_id, $by->id),
                    SourceType::Penalty => throw new CannotIssue(FlagPenalty::REASON),
                    SourceType::Document => throw new CannotIssue('Origem inválida.'),
                };
            } catch (CannotIssue $x) {
                throw ValidationException::withMessages(['pending' => $x->getMessage()]);
            }
            $p->fill(['resolved_at' => now()])->save();

            return $document;
        }, 3);
    }
}
