<?php

namespace App\Modules\Organization\Domain\Concerns;

use App\Modules\Organization\Domain\Models\Branch;
use App\Modules\Organization\Domain\Scopes\BranchScope;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Aplica o isolamento por delegação (ADR 004) a modelos operacionais com coluna `branch_id`.
 *
 * Usar em todos os modelos operacionais. Contornar o scope (`withoutGlobalScope`) exige justificação em revisão.
 *
 * @mixin Model
 */
trait BelongsToBranch
{
    public static function bootBelongsToBranch(): void
    {
        static::addGlobalScope(new BranchScope);
    }

    /**
     * @return BelongsTo<Branch, $this>
     */
    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }
}
