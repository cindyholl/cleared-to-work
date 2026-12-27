<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class UpdateCompanyBrandingRequest extends FormRequest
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
            'colour' => ['nullable', 'string', 'regex:/^#[0-9A-Fa-f]{6}$/'],
            'logo' => ['nullable', 'file', 'mimes:jpg,jpeg,png,webp', 'max:2048'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            if (! $this->filled('colour') && ! $this->hasFile('logo')) {
                $validator->errors()->add('colour', 'Add a logo, a main colour, or both.');
            }
        });
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('colour'))) {
            $this->merge([
                'colour' => strtolower(trim($this->input('colour'))),
            ]);
        }
    }
}
