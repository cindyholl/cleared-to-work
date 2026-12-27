<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

class UpdateCompanyWorkplaceRequest extends FormRequest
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
            'sds_location' => ['required', 'string', 'max:160'],
            'eyewash_location' => ['required', 'string', 'max:160'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'sds_location.required' => 'Add where the data sheets are kept.',
            'eyewash_location.required' => 'Add where the closest eyewash is.',
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'sds_location' => is_string($this->input('sds_location')) ? trim($this->input('sds_location')) : $this->input('sds_location'),
            'eyewash_location' => is_string($this->input('eyewash_location')) ? trim($this->input('eyewash_location')) : $this->input('eyewash_location'),
        ]);
    }
}
