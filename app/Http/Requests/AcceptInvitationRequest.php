<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;
use App\Models\Invitation;
use App\Models\User;
use App\Support\MobileNumber;
use Illuminate\Foundation\Http\FormRequest;

class AcceptInvitationRequest extends FormRequest
{
    use PasswordValidationRules;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $invitation = Invitation::findByPlainToken((string) $this->route('token'));
        $existing = $invitation
            ? User::query()->where('email', $invitation->email)->first()
            : null;

        if ($existing !== null) {
            return [];
        }

        return [
            'name' => ['required', 'string', 'max:120'],
            'mobile' => [
                'nullable',
                'string',
                'max:32',
                function (string $attribute, mixed $value, \Closure $fail): void {
                    if ($value === null || $value === '') {
                        return;
                    }

                    if (! is_string($value) || ! MobileNumber::isValid($value)) {
                        $fail('Enter a 10-digit mobile number.');
                    }
                },
            ],
            'password' => $this->passwordRules(),
        ];
    }

    protected function prepareForValidation(): void
    {
        if ($this->exists('mobile')) {
            $this->merge([
                'mobile' => MobileNumber::normalize(
                    is_string($this->input('mobile')) ? $this->input('mobile') : null,
                ),
            ]);
        }
    }
}
