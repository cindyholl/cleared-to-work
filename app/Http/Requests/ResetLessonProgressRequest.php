<?php

namespace App\Http\Requests;

use App\Models\Assignment;
use App\Models\Company;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;

class ResetLessonProgressRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $assignment = $this->route('assignment');
        $lesson = $this->route('lesson');

        return $company instanceof Company
            && $assignment instanceof Assignment
            && $lesson instanceof Lesson
            && $assignment->company_id === $company->id
            && $lesson->company_id === $company->id
            && ($this->user()?->can('manageTraining', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }
}
