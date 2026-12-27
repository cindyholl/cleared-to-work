<?php

namespace App\Support;

use App\Models\Assignment;
use App\Models\Certificate;
use App\Models\LessonProgress;
use App\Models\Membership;
use App\Models\PathCertificate;

class PersonRecords
{
    public static function exist(Membership $membership): bool
    {
        $companyId = $membership->company_id;
        $userId = $membership->user_id;

        return Assignment::query()->withoutGlobalScopes()
            ->where('company_id', $companyId)
            ->where('user_id', $userId)
            ->exists()
            || LessonProgress::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->exists()
            || Certificate::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->exists()
            || PathCertificate::query()->withoutGlobalScopes()
                ->where('company_id', $companyId)
                ->where('user_id', $userId)
                ->exists();
    }
}
