<?php

namespace App\Policies;

use App\Models\Company;
use App\Models\User;

class CompanyPolicy
{
    public function viewAny(User $user): bool
    {
        return true;
    }

    public function view(User $user, Company $company): bool
    {
        return $user->belongsToCompany($company);
    }

    public function create(User $user): bool
    {
        return $user->isPlatformOwner();
    }

    public function invite(User $user, Company $company): bool
    {
        return $this->manageTraining($user, $company);
    }

    public function manageTraining(User $user, Company $company): bool
    {
        if ($user->isPlatformOwner()) {
            return true;
        }

        return $user->isCompanyAdmin($company);
    }
}
