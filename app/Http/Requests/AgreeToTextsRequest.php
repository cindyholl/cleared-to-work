<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Support\MobileNumber;
use Illuminate\Foundation\Http\FormRequest;

class AgreeToTextsRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company instanceof Company
            && ($this->user()?->belongsToCompany($company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'mobile' => [
                'required',
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if (! is_string($value) || ! MobileNumber::isValid($value)) {
                        $fail('Enter a 10-digit mobile number.');
                    }
                },
            ],
            'agreed' => ['accepted'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('mobile')) {
            $this->merge([
                'mobile' => MobileNumber::normalize((string) $this->input('mobile')),
            ]);
        }
    }
}
