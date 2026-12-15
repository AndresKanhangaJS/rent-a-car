<?php

namespace App\Modules\Organization\Application;

use App\Models\User;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Database\Eloquent\Collection;

/**
 * Fonte única de verdade sobre "onde" um utilizador pode actuar (ADR 004 / ADR 005 revisto).
 */
class BranchAccess
{
    /** @var array<int, list<int>> */
    private array $cache = [];

    /** @var array<int, Collection<int, Branch>> */
    private array $selectable = [];

    public function hasGlobalAccess(User $user): bool
    {
        return $user->role()?->isGlobal() ?? false;
    }

    /**
     * IDs das delegações acessíveis. Para acesso global devolve todas as delegações.
     *
     * @return list<int>
     */
    public function branchIdsFor(User $user): array
    {
        return $this->cache[$user->id] ??= array_values(array_map('intval', $this->hasGlobalAccess($user)
            ? Branch::query()->pluck('id')->all()
            : $user->branches()->pluck('branches.id')->all()));
    }

    public function canAccess(User $user, int $branchId): bool
    {
        return $this->hasGlobalAccess($user) || in_array($branchId, $this->branchIdsFor($user), true);
    }

    /**
     * Delegações activas que o utilizador pode seleccionar como "delegação activa".
     *
     * @return Collection<int, Branch>
     */
    public function selectableBranches(User $user): Collection
    {
        return $this->selectable[$user->id] ??= $this->querySelectable($user);
    }

    /**
     * @return Collection<int, Branch>
     */
    private function querySelectable(User $user): Collection
    {
        $query = Branch::query()->active()->orderBy('name')->select(['id', 'code', 'name']);

        if (! $this->hasGlobalAccess($user)) {
            $query->whereIn('id', $this->branchIdsFor($user));
        }

        return $query->get();
    }

    /**
     * Partilham pelo menos uma delegação (usado para visibilidade de colaboradores).
     */
    public function sharesBranch(User $viewer, User $other): bool
    {
        if ($this->hasGlobalAccess($viewer)) {
            return true;
        }

        $otherIds = $other->relationLoaded('branches')
            ? $other->branches->modelKeys()
            : $other->branches()->pluck('branches.id')->all();

        return array_intersect($this->branchIdsFor($viewer), array_map('intval', $otherIds)) !== [];
    }

    public function flush(): void
    {
        $this->cache = [];
        $this->selectable = [];
    }
}
