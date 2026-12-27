<?php

namespace App\Http\Requests;

use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;

class StoreCertificateRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $lesson = $this->route('lesson');
        $user = $this->user();

        if (! $company instanceof Company || ! $lesson instanceof Lesson || $user === null) {
            return false;
        }

        if ($lesson->company_id !== $company->id || $lesson->type !== Lesson::TYPE_LINK) {
            return false;
        }

        $pathIds = LearningPathLesson::query()
            ->where('lesson_id', $lesson->id)
            ->pluck('learning_path_id');

        $assigned = Assignment::query()
            ->where('user_id', $user->id)
            ->whereIn('learning_path_id', $pathIds)
            ->exists();

        if (! $assigned) {
            return false;
        }

        return ! Certificate::query()
            ->where('user_id', $user->id)
            ->where('lesson_id', $lesson->id)
            ->exists();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'certificate' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png,webp', 'max:10240'],
            'expires_on' => ['nullable', 'date'],
        ];
    }
}
