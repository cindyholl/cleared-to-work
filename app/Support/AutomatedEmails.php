<?php

namespace App\Support;

use App\Mail\CompanySignedUp;
use App\Mail\EnquiryReceived;
use App\Mail\InvitationMail;
use App\Mail\ModuleCongratsMail;
use App\Mail\ModuleEmailHeldMail;
use App\Mail\PathAssignedMail;
use App\Mail\PathReminderMail;
use App\Mail\SignedPolicyCopyMail;
use App\Models\AutomatedEmailSend;
use App\Models\Company;
use App\Models\StarterPathModule;
use Illuminate\Mail\Events\MessageSent;
use Illuminate\Support\Facades\Log;
use Throwable;

class AutomatedEmails
{
    /**
     * @return list<array{kind: string, title: string, recipient: string, when: string, status: string, template_url: string}>
     */
    public static function catalog(): array
    {
        $titles = StarterPathModule::query()->orderBy('position')->pluck('title');
        $hasSafety = $titles->contains(fn (string $title) => mb_strtolower(trim($title)) === 'worker health and safety awareness');
        $hasWhmis = $titles->contains(fn (string $title) => str_contains(mb_strtolower($title), 'whmis'));

        $emails = [
            [
                'kind' => 'module-1-congrats',
                'title' => 'Module 1 congratulations',
                'recipient' => 'the learner',
                'when' => 'When Worker Health And Safety Awareness is finished and the policy is signed. The email includes the contact sheet and the signed policy.',
                'status' => self::moduleStatus(1, $hasSafety),
            ],
            [
                'kind' => 'module-2-congrats',
                'title' => 'Module 2 congratulations',
                'recipient' => 'the learner',
                'when' => 'When a WHMIS module is finished and the policy is signed. The email includes the contact sheet and the signed policy.',
                'status' => self::moduleStatus(2, $hasWhmis),
            ],
            [
                'kind' => 'signed-policy-copy',
                'title' => 'Signed policy copy',
                'recipient' => 'the policy records email, or the company contact email',
                'when' => 'At the same time as the module congratulations email.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'module-held',
                'title' => 'Module email waiting',
                'recipient' => 'the company contact email',
                'when' => 'When a learner signs and a required company field is still empty.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'path-assigned',
                'title' => 'Path assigned',
                'recipient' => 'the learner',
                'when' => 'When a learning path is assigned.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'path-reminder',
                'title' => 'Path reminder',
                'recipient' => 'the learner',
                'when' => 'When a reminder is sent for an unfinished path.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'invitation',
                'title' => 'Invitation',
                'recipient' => 'the invited person',
                'when' => 'When someone is invited to a company.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'company-signed-up',
                'title' => 'Company signed up',
                'recipient' => (string) config('mail.enquiry_to', 'hello@clearedtowork.ca'),
                'when' => 'When a company creates an account.',
                'status' => 'Ready',
            ],
            [
                'kind' => 'enquiry',
                'title' => 'Enquiry',
                'recipient' => (string) config('mail.enquiry_to', 'hello@clearedtowork.ca'),
                'when' => 'When someone sends the public enquiry form.',
                'status' => 'Ready',
            ],
        ];

        return array_map(function (array $email): array {
            $email['template_url'] = route('automated-emails.template', $email['kind']);

            return $email;
        }, $emails);
    }

    /**
     * @return array{title: string, type: string, body: string}|null
     */
    public static function template(string $kind): ?array
    {
        $title = collect(self::catalog())->firstWhere('kind', $kind)['title'] ?? null;

        if (! is_string($title)) {
            return null;
        }

        if ($kind === 'module-1-congrats' || $kind === 'module-2-congrats') {
            $pack = $kind === 'module-2-congrats' ? 2 : 1;
            $path = ModulePdf::directory().'/module-'.$pack.'-congrats-email.html';

            if (! is_file($path)) {
                return null;
            }

            return [
                'title' => $title,
                'type' => 'html',
                'body' => (string) file_get_contents($path),
            ];
        }

        $body = match ($kind) {
            'path-assigned' => "Company name\n\nPath title is assigned to you.\nDue date.\n\nOpen the path:\nPath link\n\nThis email does not include a password.",
            'path-reminder' => "Company name\n\nPath title is due soon.\nDue date.\n\nOpen the path:\nPath link\n\nThis email does not include a password.",
            default => self::bladeTemplate($kind),
        };

        if ($body === null) {
            return null;
        }

        return [
            'title' => $title,
            'type' => 'text',
            'body' => $body,
        ];
    }

    public static function record(MessageSent $event): void
    {
        try {
            $mailable = $event->data['__laravel_mailable'] ?? null;
            $kind = self::kindFor(is_string($mailable) ? $mailable : null, $event->data);
            $to = $event->message->getTo();
            $recipient = $to[0]->getAddress() ?? '';

            if ($kind === null || $recipient === '') {
                return;
            }

            AutomatedEmailSend::query()->create([
                'kind' => $kind,
                'recipient' => $recipient,
                'subject' => (string) $event->message->getSubject(),
                'company_name' => self::companyName($event->data),
                'sent_at' => now(),
            ]);
        } catch (Throwable $exception) {
            Log::warning('Could not record an automated email.', [
                'message' => $exception->getMessage(),
            ]);
        }
    }

    /**
     * @return list<array{id: int, kind: string, title: string, recipient: string, subject: string, company_name: string|null, sent_at: string}>
     */
    public static function recent(): array
    {
        $titles = collect(self::catalog())->mapWithKeys(fn (array $email) => [$email['kind'] => $email['title']]);

        return AutomatedEmailSend::query()
            ->orderByDesc('sent_at')
            ->orderByDesc('id')
            ->get()
            ->map(fn (AutomatedEmailSend $send) => [
                'id' => $send->id,
                'kind' => $send->kind,
                'title' => $titles[$send->kind] ?? $send->kind,
                'recipient' => $send->recipient,
                'subject' => $send->subject,
                'company_name' => $send->company_name,
                'sent_at' => $send->sent_at->timezone((string) config('app.timezone'))->format('j M Y H:i'),
            ])
            ->all();
    }

    private static function bladeTemplate(string $kind): ?string
    {
        $view = match ($kind) {
            'signed-policy-copy' => 'mail.signed-policy-copy',
            'module-held' => 'mail.module-email-held',
            'invitation' => 'mail.invitation',
            'company-signed-up' => 'mail.company-signed-up',
            'enquiry' => 'mail.enquiry-received',
            default => null,
        };

        if ($view === null) {
            return null;
        }

        $path = resource_path('views/'.str_replace('.', '/', $view).'.blade.php');

        return is_file($path) ? (string) file_get_contents($path) : null;
    }

    private static function moduleStatus(int $pack, bool $moduleOnPath): string
    {
        $directory = ModulePdf::directory();
        $ready = is_file($directory.'/module-'.$pack.'-congrats-email.html')
            && is_file($directory.'/module-'.$pack.'-contact-sheet-template.html');

        if (! $ready) {
            return 'The email or contact sheet is missing.';
        }

        if (! $moduleOnPath) {
            return $pack === 2
                ? 'Templates are ready. This email waits for WHMIS.'
                : 'Templates are ready. This module is not on the path.';
        }

        return 'Ready';
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function kindFor(?string $mailable, array $data): ?string
    {
        if ($mailable === ModuleCongratsMail::class) {
            return ((int) ($data['pack'] ?? 0)) === 2 ? 'module-2-congrats' : 'module-1-congrats';
        }

        return match ($mailable) {
            SignedPolicyCopyMail::class => 'signed-policy-copy',
            ModuleEmailHeldMail::class => 'module-held',
            PathAssignedMail::class => 'path-assigned',
            PathReminderMail::class => 'path-reminder',
            InvitationMail::class => 'invitation',
            CompanySignedUp::class => 'company-signed-up',
            EnquiryReceived::class => 'enquiry',
            default => null,
        };
    }

    /**
     * @param  array<string, mixed>  $data
     */
    private static function companyName(array $data): ?string
    {
        foreach (['company', 'assignment', 'invitation'] as $key) {
            $value = $data[$key] ?? null;

            if ($value instanceof Company) {
                return $value->name;
            }

            if (is_object($value) && isset($value->company) && $value->company instanceof Company) {
                return $value->company->name;
            }

            if (is_object($value) && isset($value->learningPath) && is_object($value->learningPath) && isset($value->learningPath->company)) {
                return $value->learningPath->company->name;
            }
        }

        $mailableCompany = $data['company'] ?? null;

        return $mailableCompany instanceof Company ? $mailableCompany->name : null;
    }
}
