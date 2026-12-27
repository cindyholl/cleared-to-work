<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPath;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReorderPathLessonsRequest extends FormRequest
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
            'item_ids' => ['required', 'array', 'min:1'],
            'item_ids.*' => ['integer', 'distinct'],
            'module_id' => ['nullable', 'integer'],
            'part_id' => ['nullable', 'integer'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $path = $this->route('learning_path');

            if (! $path instanceof LearningPath || $validator->errors()->isNotEmpty()) {
                return;
            }

            $submitted = array_map(
                fn (mixed $id): int => (int) $id,
                $this->validated('item_ids'),
            );
            $current = [];
            $items = $path->is_starter
                ? $path->pathLessons()
                    ->with('lesson')
                    ->where('learning_path_module_id', (int) $this->input('module_id'))
                    ->where('learning_path_part_id', $this->filled('part_id') ? (int) $this->input('part_id') : null)
                    ->get()
                : $path->pathLessons()->get(['id']);

            foreach ($items as $pathLesson) {
                $current[] = $pathLesson->id;
            }

            sort($submitted);
            sort($current);

            if ($submitted !== $current) {
                $validator->errors()->add(
                    'item_ids',
                    $path->is_starter
                        ? 'Send every lesson in this group, once each.'
                        : 'Send every item in this path, once each.',
                );
            }
        });
    }
}
