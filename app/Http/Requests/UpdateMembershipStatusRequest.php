<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class UpdateMembershipStatusRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $membership = $this->route('membership');
        $user = $this->user();

        if (! $company instanceof Company || ! $membership instanceof Membership || $user === null) {
            return false;
        }

        if ($membership->company_id !== $company->id) {
            return false;
        }

        if (! $user->can('manageTraining', $company)) {
            return false;
        }

        if ($membership->user_id === $user->id) {
            return false;
        }

        if ($user->isPlatformOwner()) {
            return true;
        }

        return $membership->role === Membership::ROLE_EMPLOYEE;
    }
}
