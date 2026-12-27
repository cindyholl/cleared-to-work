<?php

namespace App\Http\Requests;

use App\Models\Assignment;
use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

class ResetAssignmentProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $assignment = $this->route('assignment');

        return $company instanceof Company
            && $assignment instanceof Assignment
            && $assignment->company_id === $company->id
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
