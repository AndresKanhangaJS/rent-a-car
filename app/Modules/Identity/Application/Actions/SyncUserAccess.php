<?php

namespace App\Modules\Identity\Application\Actions;

use App\Models\User;
use App\Modules\Identity\Domain\Enums\Role;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Validation\ValidationException;

/**
 * Define papel e delegações de um utilizador e regista a alteração na auditoria.
 * Papéis globais não têm afectações (acedem a todas as delegações).
 */
class SyncUserAccess
{
    public function __construct(private readonly BranchAccess $access) {}

    /**
     * @param  list<int>  $branchIds
     */
    public function handle(User $user, Role $role, array $branchIds, User $actor): void
    {
        $before = [
            'role' => $user->exists ? $user->role()?->value : null,
            'branches' => $user->branches()->pluck('branches.id')->map(fn ($id) => (int) $id)->sort()->values()->all(),
        ];

        $branchIds = $role->isGlobal() ? [] : array_values(array_unique(array_map('intval', $branchIds)));
        sort($branchIds);

        // Revalidação dentro da transacção: conflitua com o lock exclusivo de uma desactivação concorrente.
        $activeCount = Branch::query()->whereKey($branchIds)->where('is_active', true)->sharedLock()->count();

        if ($activeCount !== count($branchIds)) {
            throw ValidationException::withMessages(['branches' => 'Uma ou mais delegações seleccionadas já não estão activas.']);
        }

        $user->syncRoles([$role->value]);
        $user->branches()->sync($branchIds);
        $this->access->flush();

        $after = ['role' => $role->value, 'branches' => $branchIds];

        if ($before !== $after) {
            activity('administration')
                ->performedOn($user)
                ->causedBy($actor)
                ->event('access-changed')
                ->withProperties(['old' => $before, 'attributes' => $after])
                ->log('Papel/delegações alterados');
        }
    }
}
