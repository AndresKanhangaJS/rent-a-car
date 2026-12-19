<?php

namespace App\Modules\Billing\Application\Actions;

use App\Models\User;
use App\Modules\Billing\Domain\Enums\DocumentType;
use App\Modules\Billing\Domain\Enums\Environment;
use App\Modules\Billing\Domain\Enums\SeriesStatus;
use App\Modules\Billing\Domain\Models\Series;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\QueryException;
use Illuminate\Validation\ValidationException;

/**
 * RF-02 / F7: série por delegação, tipo e ano, com o código `<delegação><ano>` `[validar formato]`. Em homologação
 * fica logo activa; em produção fica «pedida» até a AGT a aprovar (incremento B, `solicitarSerie`).
 */
class OpenSeries
{
    public function handle(int $branchId, DocumentType $type, int $year, User $by): Series
    {
        $environment = Environment::current();
        $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) Branch::query()->whereKey($branchId)->value('code')) ?? '').$year;
        $open = Series::query()->withoutGlobalScopes()->where('branch_id', $branchId)->where('document_type', $type)->where('year', $year)
            ->where('environment', $environment)->whereIn('status', [SeriesStatus::Requested, SeriesStatus::Active])->exists();
        if ($open) {
            throw ValidationException::withMessages(['document_type' => 'Já existe uma série deste tipo para este ano na delegação.']);
        }

        $homologation = $environment === Environment::Homologation;
        try {
            return Series::query()->create([
                'branch_id' => $branchId, 'document_type' => $type, 'code' => $code, 'year' => $year, 'environment' => $environment,
                'status' => $homologation ? SeriesStatus::Active : SeriesStatus::Requested, 'created_by' => $by->id,
                'approved_at' => $homologation ? now() : null,
            ]);
        } catch (QueryException) {
            throw ValidationException::withMessages(['document_type' => "O código de série {$code} já existe para este tipo e ano."]);
        }
    }
}
