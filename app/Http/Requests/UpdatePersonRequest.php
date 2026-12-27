<?php

namespace App\Http\Requests;

class UpdatePersonRequest extends ManagePersonRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:255'],
            'mobile' => ['nullable', 'string', 'max:30'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $mobile = $this->input('mobile');

        $this->merge([
            'name' => trim((string) $this->input('name')),
            'mobile' => is_string($mobile) && trim($mobile) !== '' ? trim($mobile) : null,
        ]);
    }
}
