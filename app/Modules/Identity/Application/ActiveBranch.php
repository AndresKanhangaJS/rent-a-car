<?php

namespace App\Modules\Identity\Application;

use App\Models\User;
use App\Modules\Organization\Application\BranchAccess;
use App\Modules\Organization\Domain\Models\Branch;
use Illuminate\Contracts\Session\Session;

/**
 * Delegação activa (RF-08): filtro por defeito da UI, guardado na sessão e sempre revalidado.
 * Não é um mecanismo de segurança — o isolamento é garantido por BranchScope/Policies.
 * Para papéis globais, `null` significa "todas as delegações".
 */
class ActiveBranch
{
    private const string KEY = 'active_branch_id';

    public function __construct(
        private readonly Session $session,
        private readonly BranchAccess $access,
    ) {}

    public function get(User $user): ?Branch
    {
        $selectable = $this->access->selectableBranches($user);
        $id = $this->session->get(self::KEY);

        $branch = $selectable->firstWhere('id', $id);

        if ($branch === null && ! $this->access->hasGlobalAccess($user)) {
            $branch = $selectable->first();
        }

        if ($id !== $branch?->id) {
            $this->session->put(self::KEY, $branch?->id);
        }

        return $branch;
    }

    public function set(User $user, ?int $branchId): bool
    {
        if ($branchId === null) {
            if (! $this->access->hasGlobalAccess($user)) {
                return false;
            }
        } elseif ($this->access->selectableBranches($user)->doesntContain('id', $branchId)) {
            return false;
        }

        $this->session->put(self::KEY, $branchId);

        return true;
    }
}
