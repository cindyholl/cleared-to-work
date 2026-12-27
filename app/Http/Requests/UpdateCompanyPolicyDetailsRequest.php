<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyPolicyDetailsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company instanceof Company
            && ($this->user()?->can('manageTraining', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'owner_name' => ['required', 'string', 'max:80'],
            'owner_phone' => ['nullable', 'string', 'max:40', 'regex:/^[0-9+().\\-\\s]+$/'],
            'safety_rep' => ['required', 'string', 'max:80'],
            'first_aid' => ['required', 'string', 'max:80'],
            'policy_date' => ['required', 'date'],
            'policy_records_email' => ['nullable', 'email', 'max:255'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'owner_name.required' => 'Add the owner name.',
            'owner_phone.regex' => 'Use a phone number with digits, spaces, or dashes.',
            'policy_records_email.email' => 'Use an email address for policy records.',
            'safety_rep.required' => 'Add the health and safety rep.',
            'first_aid.required' => 'Add who gives first aid.',
            'policy_date.required' => 'Add the policy date.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'owner_name' => is_string($this->input('owner_name')) ? trim($this->input('owner_name')) : $this->input('owner_name'),
            'owner_phone' => $this->blankToNull($this->input('owner_phone')),
            'policy_records_email' => $this->blankToNull($this->input('policy_records_email')),
            'safety_rep' => is_string($this->input('safety_rep')) ? trim($this->input('safety_rep')) : $this->input('safety_rep'),
            'first_aid' => is_string($this->input('first_aid')) ? trim($this->input('first_aid')) : $this->input('first_aid'),
        ]);
    }

    private function blankToNull(mixed $value): mixed
    {
        if (! is_string($value)) {
            return $value;
        }

        $trimmed = trim($value);

        return $trimmed === '' ? null : $trimmed;
    }
}
