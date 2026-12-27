<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Support\CompanyBilling;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Validator;

class ReduceSeatsRequest extends FormRequest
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
        return [
            'seats' => ['required', 'integer', 'min:0', 'max:1000'],
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $company = $this->route('company');

            if (! $company instanceof Company || $validator->errors()->isNotEmpty()) {
                return;
            }

            $seats = CompanyBilling::seats($company);
            $requested = (int) $this->input('seats');
            $minimum = $seats['minimum'];

            if ($requested < $minimum) {
                $validator->errors()->add(
                    'seats',
                    $minimum === 1
                        ? 'You cannot go below 1 seat while that seat is in use.'
                        : 'You cannot go below '.$minimum.' seats while those seats are in use.',
                );

                return;
            }

            if ($requested >= $seats['paid']) {
                $validator->errors()->add(
                    'seats',
                    'Choose a lower number of seats. Buy seats to add more.',
                );
            }
        });
    }
}
