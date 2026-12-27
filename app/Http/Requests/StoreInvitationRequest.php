<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\LearningPathLesson;
use App\Models\Membership;
use App\Models\User;
use App\Support\CompanyBilling;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreInvitationRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');

        return $company instanceof Company
            && ($this->user()?->can('invite', $company) ?? false);
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $company = $this->route('company');
        $user = $this->user();

        $roles = [Membership::ROLE_EMPLOYEE];

        if ($user?->isPlatformOwner()) {
            $roles[] = Membership::ROLE_ADMIN;
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'email' => [
                'required',
                'email',
                'max:255',
                function (string $attribute, mixed $value, \Closure $fail) use ($company): void {
                    if (! $company instanceof Company || ! is_string($value)) {
                        return;
                    }

                    $existing = User::query()->where('email', $value)->first();

                    if ($existing === null) {
                        return;
                    }

                    $alreadyMember = Membership::query()
                        ->withoutGlobalScopes()
                        ->where('company_id', $company->id)
                        ->where('user_id', $existing->id)
                        ->where('is_active', true)
                        ->exists();

                    if ($alreadyMember) {
                        $fail('That person already belongs to this company.');
                    }
                },
            ],
            'role' => [
                'required',
                'string',
                Rule::in($roles),
                function (string $attribute, mixed $value, \Closure $fail) use ($company): void {
                    if (! $company instanceof Company) {
                        return;
                    }

                    if (! CompanyBilling::canInvite($company)) {
                        $fail($company->billing_status === Company::BILLING_TRIAL_ENDED
                            ? 'Upgrade on the Subscription page before inviting someone.'
                            : 'Pay the yearly fee before inviting someone.');

                        return;
                    }

                    if ($value === Membership::ROLE_EMPLOYEE
                        && CompanyBilling::needsPaidSeat($company)
                        && CompanyBilling::seats($company)['free'] < 1) {
                        $fail('Buy an employee seat before inviting someone.');
                    }
                },
            ],
            'learning_path_id' => [
                'nullable',
                'integer',
                Rule::exists('learning_paths', 'id')->where(
                    fn ($query) => $query->where('company_id', $company instanceof Company ? $company->id : 0),
                ),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    $hasLessons = LearningPathLesson::query()
                        ->where('learning_path_id', (int) $value)
                        ->exists();

                    if (! $hasLessons) {
                        $fail('Add at least one lesson before assigning this path.');
                    }
                },
            ],
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->has('email')) {
            $this->merge([
                'email' => strtolower((string) $this->input('email')),
            ]);
        }

        if ($this->input('learning_path_id') === '') {
            $this->merge([
                'learning_path_id' => null,
            ]);
        }
    }
}
