<?php

namespace App\Modules\Organization\Application\Actions;

use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Cria ou actualiza uma delegação, garantindo uma única sede (RN-03).
 */
class SaveBranch
{
    /**
     * @param  array<string, mixed>  $data  dados validados por BranchRequest
     */
    public function handle(array $data, ?Branch $branch = null): Branch
    {
        return DB::transaction(function () use ($data, $branch) {
            if ($branch !== null) {
                unset($data['code']); // RN-02: código imutável
                $branch = Branch::query()->whereKey($branch->id)->lockForUpdate()->firstOrFail();
            }

            if ($data['is_headquarters'] && $branch !== null && ! $branch->is_active) {
                throw ValidationException::withMessages(['is_headquarters' => 'Uma delegação inactiva não pode ser a sede.']);
            }

            // A unicidade da sede é garantida pela BD (índice único em headquarters_flag);
            // o lock serializa a troca de sede.
            if ($data['is_headquarters']) {
                // Lock evita duas sedes em pedidos concorrentes.
                Branch::query()->where('is_headquarters', true)->lockForUpdate()->get()
                    ->reject(fn (Branch $hq) => $hq->is($branch))
                    ->each(fn (Branch $hq) => $hq->update(['is_headquarters' => false]));
            }

            $branch ??= new Branch;
            $branch->fill($data)->save();

            return $branch;
        });
    }
}
