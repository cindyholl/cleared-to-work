<?php

namespace App\Support;

use App\Mail\ModuleCongratsMail;
use App\Mail\ModuleEmailHeldMail;
use App\Mail\SignedPolicyCopyMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\LearningPath;
use App\Models\LearningPathLesson;
use App\Models\LearningPathModule;
use App\Models\Lesson;
use App\Models\ModuleCompletionMail;
use App\Models\PolicySignoff;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;
use Throwable;

class ModuleCongrats
{
    public static function afterSign(Assignment $assignment, Lesson $lesson, PolicySignoff $signoff): void
    {
        $path = LearningPath::query()->withoutGlobalScopes()->find($assignment->learning_path_id);

        if (! $path instanceof LearningPath || ! $path->is_starter) {
            return;
        }

        $item = LearningPathLesson::query()
            ->withoutGlobalScopes()
            ->where('learning_path_id', $path->id)
            ->where('lesson_id', $lesson->id)
            ->first();

        if (! $item instanceof LearningPathLesson || $item->learning_path_module_id === null) {
            return;
        }

        $module = LearningPathModule::query()->withoutGlobalScopes()->find($item->learning_path_module_id);

        if (! $module instanceof LearningPathModule) {
            return;
        }

        $pack = self::packFor($module->title);

        if ($pack === null || ! self::moduleComplete($path, $assignment, $module->id)) {
            return;
        }

        $row = ModuleCompletionMail::query()->firstOrCreate(
            [
                'assignment_id' => $assignment->id,
                'learning_path_module_id' => $module->id,
            ],
            [
                'company_id' => $assignment->company_id,
                'user_id' => $assignment->user_id,
                'policy_signoff_id' => $signoff->id,
                'pack' => $pack,
                'status' => ModuleCompletionMail::STATUS_HELD,
            ],
        );

        self::deliver($row);
    }

    public static function releaseHeld(Company $company): void
    {
        ModuleCompletionMail::query()
            ->where('company_id', $company->id)
            ->where('status', ModuleCompletionMail::STATUS_HELD)
            ->orderBy('id')
            ->each(fn (ModuleCompletionMail $row) => self::deliver($row));
    }

    public static function contactMatchesOwner(Company $company): bool
    {
        $contact = mb_strtolower(trim((string) $company->contact_name));
        $owner = mb_strtolower(trim((string) $company->owner_name));

        return $contact !== '' && $contact === $owner;
    }

    public static function packFor(string $title): ?int
    {
        $normalized = mb_strtolower(trim($title));

        if ($normalized === 'worker health and safety awareness') {
            return 1;
        }

        if (str_contains($normalized, 'whmis')) {
            return 2;
        }

        return null;
    }

    /**
     * @return list<string>
     */
    public static function missingLabels(Company $company, int $pack): array
    {
        $labels = [];

        foreach (self::requiredFields($pack) as $field => $label) {
            if (trim((string) $company->{$field}) === '') {
                $labels[] = $label;
            }
        }

        return $labels;
    }

    private static function deliver(ModuleCompletionMail $row): void
    {
        if ($row->status === ModuleCompletionMail::STATUS_SENT) {
            return;
        }

        $assignment = Assignment::query()->withoutGlobalScopes()->with('user')->find($row->assignment_id);
        $company = Company::query()->find($row->company_id);
        $signoff = PolicySignoff::query()->withoutGlobalScopes()->with('lesson')->find($row->policy_signoff_id);

        if (! $assignment instanceof Assignment || ! $company instanceof Company || ! $signoff instanceof PolicySignoff) {
            return;
        }

        $user = $assignment->user;

        if (! $user instanceof User || ! is_string($user->email) || $user->email === '') {
            return;
        }

        $missing = self::missingLabels($company, $row->pack);

        if ($missing !== []) {
            $row->forceFill([
                'status' => ModuleCompletionMail::STATUS_HELD,
                'missing_fields' => $missing,
            ])->save();

            self::tellCompany($company, $user, $row, $missing);

            return;
        }

        try {
            $sheet = ModulePdf::contactSheet($row->pack, self::sheetValues($company, $user, $signoff, $row->pack));
            $policy = self::policyPdf($company, $signoff);
        } catch (Throwable $exception) {
            Log::warning('Module congratulations PDF failed.', [
                'assignment_id' => $assignment->id,
                'message' => $exception->getMessage(),
            ]);

            return;
        }

        $path = LearningPath::query()->withoutGlobalScopes()->find($assignment->learning_path_id);
        $pathUrl = $path instanceof LearningPath
            ? route('companies.paths.show', [$company, $path])
            : route('companies.show', $company);

        $sheetName = $row->pack === 2 ? 'If-something-goes-wrong.pdf' : 'Who-to-call-at-work.pdf';
        $policyName = 'Signed-policy.pdf';

        Mail::to($user->email)->send(new ModuleCongratsMail(
            $company,
            $row->pack,
            self::emailHtml($row->pack, $company, $user, $pathUrl),
            self::emailText($row->pack, $company, $user, $pathUrl),
            $sheet,
            $sheetName,
            $policy,
            $policyName,
        ));

        $recordsEmail = self::recordsEmail($company);

        if ($recordsEmail !== null) {
            Mail::to($recordsEmail)->send(new SignedPolicyCopyMail(
                $company,
                $user->name,
                $signoff->lesson?->title ?: 'the policy',
                $policy,
                $policyName,
            ));
        }

        $row->forceFill([
            'status' => ModuleCompletionMail::STATUS_SENT,
            'missing_fields' => null,
            'sent_at' => now(),
        ])->save();
    }

    /**
     * @param  list<string>  $missing
     */
    private static function tellCompany(Company $company, User $user, ModuleCompletionMail $row, array $missing): void
    {
        if ($row->held_notice_sent_at !== null) {
            return;
        }

        $email = is_string($company->contact_email) ? trim($company->contact_email) : '';

        if ($email === '') {
            return;
        }

        Mail::to($email)->send(new ModuleEmailHeldMail($company, $user->name, $row->pack, $missing));

        $row->forceFill(['held_notice_sent_at' => now()])->save();
    }

    private static function moduleComplete(LearningPath $path, Assignment $assignment, int $moduleId): bool
    {
        $modules = StarterPathOutline::companyModules(
            $path,
            PathProgress::completedLessonIds($assignment),
            StarterPathOutline::signedPolicyLessonIds($assignment),
        );

        foreach ($modules as $module) {
            if ((int) $module['id'] === $moduleId) {
                return (bool) $module['complete'];
            }
        }

        return false;
    }

    /**
     * @return array<string, string>
     */
    private static function requiredFields(int $pack): array
    {
        $shared = [
            'contact_name' => 'Who to call name',
            'contact_phone' => 'Who to call phone',
            'first_aid' => 'First aid',
        ];

        if ($pack === 2) {
            return $shared + [
                'sds_location' => 'Data sheets',
                'eyewash_location' => 'Closest eyewash',
            ];
        }

        return $shared + [
            'owner_name' => 'Owner name',
            'owner_phone' => 'Owner phone',
            'safety_rep' => 'Health and safety rep',
        ];
    }

    /**
     * @return array<string, string>
     */
    private static function sheetValues(Company $company, User $user, PolicySignoff $signoff, int $pack): array
    {
        $values = [
            'company_name' => $company->name,
            'learner_name' => $user->name,
            'completed_date' => $signoff->signed_at?->timezone((string) config('app.timezone'))->format('j F Y') ?? '',
            'contact_role' => CompanyContact::roleLabel($company->contact_role),
            'contact_name' => trim((string) $company->contact_name),
            'contact_phone' => trim((string) $company->contact_phone),
            'first_aid' => trim((string) $company->first_aid),
        ];

        if ($pack === 2) {
            $values['sds_location'] = trim((string) $company->sds_location);
            $values['eyewash_location'] = trim((string) $company->eyewash_location);

            return $values;
        }

        $values['owner_name'] = trim((string) $company->owner_name);
        $values['owner_phone'] = trim((string) $company->owner_phone);
        $values['safety_rep'] = trim((string) $company->safety_rep);

        return $values;
    }

    private static function policyPdf(Company $company, PolicySignoff $signoff): string
    {
        $lesson = $signoff->lesson;
        $body = $lesson instanceof Lesson ? HtmlSanitizer::clean((string) $lesson->body) : '';
        $filled = CompanyContact::fill($body, $company) ?? '';
        $signature = is_string($signoff->signature_path)
            ? Storage::disk('local')->get($signoff->signature_path)
            : null;

        if (! is_string($signature) || $signature === '') {
            throw new \RuntimeException('The signature image is missing.');
        }

        return ModulePdf::signedPolicy(
            $company->name,
            $lesson?->title ?: 'Policy',
            $filled,
            (string) $signoff->signed_name,
            $signoff->signed_at?->timezone((string) config('app.timezone'))->format('j F Y') ?? '',
            $signature,
        );
    }

    private static function emailHtml(int $pack, Company $company, User $user, string $pathUrl): string
    {
        $html = file_get_contents(ModulePdf::directory().'/module-'.$pack.'-congrats-email.html');

        if (! is_string($html)) {
            throw new \RuntimeException('The congratulations email is missing.');
        }

        return str_replace(
            [
                '[[company_name]]',
                '[[learner_first_name]]',
                '[[next_section_url]]',
                '[[contact_role]]',
                '[[contact_name]]',
                '[[contact_phone]]',
            ],
            [
                e($company->name),
                e(self::firstName($user->name)),
                e($pathUrl),
                e(CompanyContact::roleLabel($company->contact_role)),
                e(trim((string) $company->contact_name)),
                e(trim((string) $company->contact_phone)),
            ],
            $html,
        );
    }

    private static function emailText(int $pack, Company $company, User $user, string $pathUrl): string
    {
        $first = self::firstName($user->name);
        $role = CompanyContact::roleLabel($company->contact_role);
        $name = trim((string) $company->contact_name);
        $phone = trim((string) $company->contact_phone);

        if ($pack === 2) {
            return implode("\n", [
                'Hi '.$first.',',
                '',
                'Congratulations. Six stories, a lot of labels, and you got to the end. Nice work.',
                '',
                'What you know now',
                'Read the label before you open the lid.',
                'If you pour it, label it.',
                'If it gets on you, rinse first and read later.',
                'If something goes wrong, get clear, warn everybody, then call.',
                '',
                'If something goes wrong is attached to this email. The signed policy is attached too.',
                '',
                'Go to the path: '.$pathUrl,
                '',
                'Something not clear? Ask.',
                $role.': '.$name,
                $phone,
            ]);
        }

        return implode("\n", [
            'Hi '.$first.',',
            '',
            'Congratulations. Seven stories, and some of them were hard to hear. You stuck with it.',
            '',
            'What you know now',
            'You can ask what could hurt you, speak up, and refuse work that isn’t safe.',
            'You know who to call when something’s wrong.',
            'Look, think, act. Every time, before you start.',
            'No label, no training? Don’t open it, and don’t use it.',
            '',
            'Who to call at work is attached to this email. The signed policy is attached too.',
            '',
            'Go to the path: '.$pathUrl,
            '',
            'Something not clear? Ask.',
            $role.': '.$name,
            $phone,
        ]);
    }

    private static function firstName(string $name): string
    {
        $first = trim(explode(' ', trim($name))[0] ?? '');

        return $first === '' ? $name : $first;
    }

    private static function recordsEmail(Company $company): ?string
    {
        $records = trim((string) $company->policy_records_email);

        if ($records !== '') {
            return $records;
        }

        $contact = trim((string) $company->contact_email);

        return $contact === '' ? null : $contact;
    }
}
