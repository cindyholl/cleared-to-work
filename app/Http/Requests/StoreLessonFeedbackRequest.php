<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;

class StoreLessonFeedbackRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $lesson = $this->route('lesson');

        return $company instanceof Company
            && $lesson instanceof Lesson
            && $lesson->company_id === $company->id
            && $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'stars' => ['required', 'integer', 'min:1', 'max:5'],
        ];
    }
}
