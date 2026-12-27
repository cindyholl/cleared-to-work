<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Models\User;
use App\Support\ReservedSubdomains;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreCompanySignupRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return $this->user() === null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'email' => ['required', 'string', 'email', 'max:255', Rule::unique(User::class)],
            'password' => $this->passwordRules(),
            'company' => ['required', 'string', 'max:120'],
            'subdomain' => [
                'required',
                'string',
                'max:63',
                'lowercase',
                'regex:/^[a-z0-9]+(?:-[a-z0-9]+)*$/',
                Rule::unique('companies', 'subdomain'),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (is_string($value) && ReservedSubdomains::contains($value)) {
                        $fail('That web address is reserved.');
                    }
                },
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'email.unique' => 'That email already has an account. Log in instead.',
            'subdomain.unique' => 'That web address is already taken.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => trim((string) $this->input('name')),
            'email' => strtolower(trim((string) $this->input('email'))),
            'company' => trim((string) $this->input('company')),
            'subdomain' => strtolower(trim((string) $this->input('subdomain'))),
        ]);
    }
}
