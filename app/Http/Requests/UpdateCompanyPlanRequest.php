<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyPlanRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPlatformOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'plan' => ['required', 'string', Rule::in([
                Company::PLAN_STANDARD,
                Company::PLAN_FOUNDING,
            ])],
        ];
    }
}
