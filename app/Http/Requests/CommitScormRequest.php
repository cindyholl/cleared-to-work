<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;

class CommitScormRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $lesson = $this->route('lesson');

        return $company instanceof Company
            && $lesson instanceof Lesson
            && $lesson->company_id === $company->id
            && $lesson->type === Lesson::TYPE_SCORM
            && $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'cmi' => ['required', 'array'],
            'cmi.*' => ['nullable', 'string', 'max:1000000'],
            'lesson_status' => ['nullable', 'string', 'max:40'],
            'score' => ['nullable', 'numeric'],
        ];
    }
}
