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

class StorePersonAssignmentRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $membership = $this->route('membership');

        return $company instanceof Company
            && $membership instanceof Membership
            && $membership->company_id === $company->id
            && ($this->user()?->can('manageTraining', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $company = $this->route('company');
        $membership = $this->route('membership');

        return [
            'learning_path_id' => [
                'required',
                'integer',
                function (string $attribute, mixed $value, \Closure $fail) use ($company, $membership): void {
                    if (! $company instanceof Company || ! $membership instanceof Membership || ! is_numeric($value)) {
                        $fail('Choose a learning path.');

                        return;
                    }

                    if (! $membership->is_active) {
                        $fail('Restore this person before enrolling them in training.');

                        return;
                    }

                    if (! CompanyBilling::canAssign($company)) {
                        $fail($company->billing_status === Company::BILLING_TRIAL_ENDED
                            ? 'Upgrade on the Subscription page before assigning a new path.'
                            : 'Pay the yearly fee before assigning a new path.');

                        return;
                    }

                    $path = LearningPath::query()
                        ->where('company_id', $company->id)
                        ->whereKey((int) $value)
                        ->first();

                    if ($path === null) {
                        $fail('Choose a learning path in this company.');

                        return;
                    }

                    if (! LearningPathLesson::query()->where('learning_path_id', $path->id)->whereNotNull('lesson_id')->exists()) {
                        $fail('Add at least one lesson before assigning this path.');

                        return;
                    }

                    $latest = CurrentAssignment::latest($membership->user_id, $path->id);

                    if ($latest !== null && PathProgress::forAssignment($latest)['status'] !== 'Done') {
                        $fail('This person already has this path open.');
                    }
                },
            ],
            'due_date' => ['nullable', 'date', 'after_or_equal:today'],
        ];
    }
}
