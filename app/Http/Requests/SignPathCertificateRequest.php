<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPath;
use Illuminate\Foundation\Http\FormRequest;

class SignPathCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $path = $this->route('learning_path');

        return $company instanceof Company
            && $path instanceof LearningPath
            && $path->company_id === $company->id
            && $this->user() !== null
            && $this->user()->belongsToCompany($company);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'signed_name' => ['required', 'string', 'max:160'],
        ];
    }
}
