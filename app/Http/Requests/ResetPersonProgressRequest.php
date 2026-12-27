<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Membership;
use Illuminate\Foundation\Http\FormRequest;

class ResetPersonProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $membership = $this->route('membership');

        return $company instanceof Company
            && $membership instanceof Membership
            && $membership->company_id === $company->id
            && ($this->user()?->can('manageTraining', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
