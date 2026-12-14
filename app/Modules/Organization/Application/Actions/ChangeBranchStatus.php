<?php

namespace App\Modules\Organization\Application\Actions;

use App\Models\User;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ChangeBranchStatus
{
    public function handle(Branch $branch, bool $active): Branch
    {
        return DB::transaction(function () use ($branch, $active) {
            // Lock + releitura: o modelo vem do route binding (fora da transacção).
            $locked = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();

            if (! $active) {
                $this->ensureCanDeactivate($locked);
            }

            $locked->update(['is_active' => $active]);
            $branch->setRawAttributes($locked->getAttributes(), true);

            return $branch;
        });
    }

    private function ensureCanDeactivate(Branch $branch): void
    {
        if ($branch->is_headquarters) {
            throw ValidationException::withMessages(['branch' => 'A sede não pode ser desactivada. Marque outra delegação como sede primeiro.']);
        }

        // RN-05: não deixar utilizadores activos sem nenhuma delegação activa.
        $stranded = User::query()
            ->where('is_active', true)
            ->whereHas('branches', fn ($q) => $q->whereKey($branch->id))
            ->whereDoesntHave('branches', fn ($q) => $q->whereKeyNot($branch->id)->where('is_active', true))
            ->exists();

        if ($stranded) {
            throw ValidationException::withMessages(['branch' => 'Existem utilizadores activos cuja única delegação é esta. Reafecte-os antes de desactivar.']);
        }
    }
}
