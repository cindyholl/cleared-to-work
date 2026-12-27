<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\Membership;
use App\Support\CompanyBilling;
use App\Support\CurrentAssignment;
use App\Support\PathProgress;
use Illuminate\Foundation\Http\FormRequest;

class StoreAssignmentRequest extends FormRequest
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
            'user_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($company, $path): void {
                    if (! $company instanceof Company || ! is_numeric($value)) {
                        $fail('Choose a person in this company.');

                        return;
                    }

                    if (! CompanyBilling::canAssign($company)) {
                        $fail($company->billing_status === Company::BILLING_TRIAL_ENDED
                            ? 'Upgrade on the Subscription page before assigning a new path.'
                            : 'Pay the yearly fee before assigning a new path.');

                        return;
                    }

                    $member = Membership::query()
                        ->where('company_id', $company->id)
                        ->where('user_id', (int) $value)
                        ->where('is_active', true)
                        ->exists();

                    if (! $member) {
                        $fail('Choose a person in this company.');

                        return;
                    }

                    if (! $path instanceof LearningPath) {
                        return;
                    }

                    if (! LearningPathLesson::query()->where('learning_path_id', $path->id)->whereNotNull('lesson_id')->exists()) {
                        $fail('Add at least one lesson before assigning this path.');

                        return;
                    }

                    $latest = CurrentAssignment::latest((int) $value, $path->id);

                    if ($latest !== null && PathProgress::forAssignment($latest)['status'] !== 'Done') {
                        $fail('That person already has this path open.');
                    }
                },
            ],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
