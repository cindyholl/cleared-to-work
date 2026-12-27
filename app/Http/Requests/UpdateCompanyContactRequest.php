<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Support\CompanyContact;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class UpdateCompanyContactRequest extends FormRequest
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
            'contact_role' => ['required', 'string', Rule::in(CompanyContact::roles())],
            'contact_name' => ['required', 'string', 'max:80'],
            'contact_phone' => ['required', 'string', 'max:40', 'regex:/^[0-9+().\\-\\s]+$/'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'contact_phone.regex' => 'Use a phone number with digits, spaces, or dashes.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'contact_name' => is_string($this->input('contact_name')) ? trim($this->input('contact_name')) : $this->input('contact_name'),
            'contact_phone' => is_string($this->input('contact_phone')) ? trim($this->input('contact_phone')) : $this->input('contact_phone'),
        ]);
    }
}
