<?php

namespace App\Http\Requests;

use App\Models\Company;
use Illuminate\Foundation\Http\FormRequest;

class StopTextsRequest extends FormRequest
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
            'stop' => ['required', 'string', 'in:STOP,stop,Stop'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('stop'))) {
            $this->merge([
                'stop' => strtoupper(trim($this->input('stop'))),
            ]);
        }
    }
}
