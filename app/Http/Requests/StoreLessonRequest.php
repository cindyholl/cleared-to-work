<?php

namespace App\Http\Requests;

use App\Models\Company;
use App\Models\Lesson;
use App\Support\CompanyBilling;
use App\Support\LessonLinks;
use App\Support\ScormPackage;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreLessonRequest extends FormRequest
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
        $type = (string) $this->input('type');

        return [
            'title' => ['required', 'string', 'max:160'],
            'type' => [
                'required',
                Rule::in([
                    Lesson::TYPE_TEXT,
                    Lesson::TYPE_VIDEO,
                    Lesson::TYPE_LINK,
                    Lesson::TYPE_SCORM,
                    Lesson::TYPE_AUDIO,
                    Lesson::TYPE_QUIZ,
                    Lesson::TYPE_POLICY,
                ]),
                function (string $attribute, mixed $value, \Closure $fail): void {
                    $company = $this->route('company');

                    if ($value === Lesson::TYPE_SCORM
                        && $company instanceof Company
                        && ! CompanyBilling::canUploadScorm($company)) {
                        $fail('Upgrade on the Subscription page before adding a SCORM lesson.');
                    }

                    if ($value === Lesson::TYPE_AUDIO && ! ($this->user()?->isPlatformOwner() ?? false)) {
                        $fail('Only the platform owner can add an audio lesson.');
                    }
                },
            ],
            'body' => [
                Rule::requiredIf($type === Lesson::TYPE_TEXT),
                'nullable',
                'string',
                'max:50000',
            ],
            'package' => [
                Rule::requiredIf($type === Lesson::TYPE_SCORM),
                'nullable',
                'file',
                'max:'.ScormPackage::MAX_KILOBYTES,
                'extensions:zip',
            ],
            'url' => [
                Rule::requiredIf(in_array($type, [Lesson::TYPE_VIDEO, Lesson::TYPE_LINK], true)),
                'nullable',
                'url:https',
                'max:2048',
                function (string $attribute, mixed $value, \Closure $fail) use ($type): void {
                    if ($type !== Lesson::TYPE_VIDEO || ! is_string($value) || $value === '') {
                        return;
                    }

                    if (LessonLinks::videoProvider($value) === null) {
                        $fail('Video lessons use a YouTube or Vimeo link.');
                    }
                },
            ],
        ];
    }
}
