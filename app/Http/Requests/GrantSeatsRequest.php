<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

class GrantSeatsRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->isPlatformOwner() ?? false;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
            'reason' => ['required', 'string', 'max:200'],
        ];
    }
}
