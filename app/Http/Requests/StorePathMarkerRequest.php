<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePathMarkerRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $path = $this->route('learning_path');

        return $company instanceof Company
            && $path instanceof LearningPath
            && $path->company_id === $company->id
            && ($this->user()?->can('manageTraining', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'kind' => ['required', Rule::in([
                LearningPathLesson::KIND_HEADING,
                LearningPathLesson::KIND_SUBHEADING,
                LearningPathLesson::KIND_BREAK,
            ])],
            'title' => [
                Rule::requiredIf(fn () => LearningPathLesson::isTitleMarker((string) $this->input('kind'))),
                'nullable',
                'string',
                'max:120',
            ],
            'position' => ['nullable', 'integer', 'min:1'],
        ];
    }
}
