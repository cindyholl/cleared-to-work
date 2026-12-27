<?php

namespace App\Support;

use App\Models\Company;
use App\Models\LessonFeedback;

class LessonFeedbackAnonymiser
{
    public static function accessHasEnded(Company $company): bool
    {
        CompanyBilling::syncTrial($company);
        $company->refresh();

        if ($company->billing_status === Company::BILLING_TRIAL_ENDED) {
            return true;
        }

        return $company->paid_access_ended_at !== null;
    }

    public static function forCompany(Company $company): int
    {
        if (! self::accessHasEnded($company)) {
            return 0;
        }

        return LessonFeedback::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->whereNull('anonymised_at')
            ->update([
                'company_id' => null,
                'user_id' => null,
                'assignment_id' => null,
                'learning_path_id' => null,
                'lesson_id' => null,
                'anonymised_at' => now(),
            ]);
    }

    public static function anonymiseEndedCompanies(): int
    {
        $changed = 0;

        Company::query()->orderBy('id')->each(function (Company $company) use (&$changed): void {
            $changed += self::forCompany($company);
        });

        return $changed;
    }
}
