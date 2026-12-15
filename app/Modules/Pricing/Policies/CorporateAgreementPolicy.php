<?php

namespace App\Modules\Pricing\Policies;

use App\Modules\Identity\Domain\Enums\Permission;

class CorporateAgreementPolicy extends PricingPolicy
{
    protected function managePermission(): Permission
    {
        return Permission::PricingAgreementsManage;
    }
}
