<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Lesson;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StorePathLessonRequest extends FormRequest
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
        $company = $this->route('company');
        $path = $this->route('learning_path');

        return [
            'lesson_id' => [
                'required',
                'integer',
                Rule::exists('lessons', 'id')->where(
                    fn ($query) => $query->where('company_id', $company instanceof Company ? $company->id : 0),
                ),
                function (string $attribute, mixed $value, \Closure $fail) use ($path): void {
                    if (! $path instanceof LearningPath || ! is_numeric($value)) {
                        return;
                    }

                    $alreadyAdded = LearningPathLesson::query()
                        ->where('learning_path_id', $path->id)
                        ->where('lesson_id', (int) $value)
                        ->exists();

                    if ($alreadyAdded) {
                        $fail('That lesson is already in this path.');
                    }

                    $lesson = Lesson::query()->whereKey((int) $value)->first();

                    if ($lesson?->type === Lesson::TYPE_REFERENCE) {
                        $fail('A reference page stays on the starter path.');
                    }
                },
            ],
            'position' => [
                'nullable',
                'integer',
                'min:1',
            ],
            'module_id' => ['nullable', 'integer'],
            'part_id' => ['nullable', 'integer'],
        ];
    }
}
