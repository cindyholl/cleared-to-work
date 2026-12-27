<?php

namespace App\Support;

use App\Models\Company;

class CompanyContact
{
    public const ROLE_SUPERVISOR = 'supervisor';

    public const ROLE_LEAD_HAND = 'lead_hand';

    /**
     * @return list<string>
     */
    public static function roles(): array
    {
        return [
            self::ROLE_SUPERVISOR,
            self::ROLE_LEAD_HAND,
        ];
    }

    public static function roleLabel(?string $role): string
    {
        return $role === self::ROLE_LEAD_HAND ? 'Lead hand' : 'Supervisor';
    }

    public static function fill(?string $html, ?Company $company): ?string
    {
        if ($html === null || $company === null) {
            return $html;
        }

        $name = trim((string) $company->contact_name);
        $phone = trim((string) $company->contact_phone);
        $sds = trim((string) $company->sds_location);
        $eyewash = trim((string) $company->eyewash_location);
        $owner = trim((string) $company->owner_name);
        $safetyRep = trim((string) $company->safety_rep);
        $firstAid = trim((string) $company->first_aid);
        $policyDate = $company->policy_date?->timezone((string) config('app.timezone'))->format('j F Y') ?? '';

        return str_replace(
            [
                '[[contact_role]]',
                '[[contact_name]]',
                '[[contact_phone]]',
                '[[sds_location]]',
                '[[eyewash_location]]',
                '[[company_name]]',
                '[[owner_name]]',
                '[[safety_rep]]',
                '[[first_aid]]',
                '[[policy_date]]',
            ],
            [
                e(self::roleLabel($company->contact_role)),
                $name === '' ? '______________________' : e($name),
                $phone === '' ? '______________________' : e($phone),
                $sds === '' ? '______________________' : e($sds),
                $eyewash === '' ? '______________________' : e($eyewash),
                e($company->name),
                $owner === '' ? '______________________' : e($owner),
                $safetyRep === '' ? '______________________' : e($safetyRep),
                $firstAid === '' ? '______________________' : e($firstAid),
                $policyDate === '' ? '______________________' : e($policyDate),
            ],
            $html,
        );
    }
}
