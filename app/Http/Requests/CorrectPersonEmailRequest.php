<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Membership;
use App\Models\User;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class CorrectPersonEmailRequest extends FormRequest
{
    public function authorize(): bool
    {
        $company = $this->route('company');
        $membership = $this->route('membership');
        $user = $this->user();

        if (! $company instanceof Company || ! $membership instanceof Membership || $user === null) {
            return false;
        }

        if ($membership->company_id !== $company->id) {
            return false;
        }

        return $user->isPlatformOwner();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $membership = $this->route('membership');
        $userId = $membership instanceof Membership ? $membership->user_id : null;

        return [
            'email' => [
                'required',
                'string',
                'email',
                'max:255',
                Rule::unique(User::class)->ignore($userId),
                function (string $attribute, mixed $value, \Closure $fail) use ($membership): void {
                    if (! $membership instanceof Membership || ! is_string($value)) {
                        return;
                    }

                    $membership->loadMissing('user');

                    if (strtolower($membership->user->email) === strtolower($value)) {
                        $fail('Enter a different email address.');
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
    }
}
