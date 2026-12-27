<?php

namespace App\Http\Requests;

use App\Concerns\PasswordValidationRules;

class SetPersonPasswordRequest extends ManagePersonRequest
{
    use PasswordValidationRules;

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'password' => $this->passwordRules(),
        ];
    }
}
