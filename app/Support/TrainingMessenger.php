<?php

namespace App\Support;

use App\Mail\PathAssignedMail;
use App\Mail\PathReminderMail;
use App\Models\Assignment;
use App\Models\Company;
use App\Models\Membership;
use App\Models\TextConsent;
use App\Models\TrainingMessage;
use App\Models\User;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class TrainingMessenger
{
    public const REMINDER_DAYS = 3;

    public function sendAssigned(Assignment $assignment): void
    {
        $this->send($assignment, TrainingMessage::KIND_ASSIGNED);
    }

    public function sendReminder(Assignment $assignment): void
    {
        $this->send($assignment, TrainingMessage::KIND_REMINDER);
    }

    public function sendDueReminders(): int
    {
        $sent = 0;

        $assignments = Assignment::query()
            ->withoutGlobalScopes()
            ->with(['user', 'learningPath.company'])
            ->whereNotNull('due_date')
            ->whereDate('due_date', '>=', now()->toDateString())
            ->whereDate('due_date', '<=', now()->addDays(self::REMINDER_DAYS)->toDateString())
            ->orderBy('id')
            ->get();

        foreach ($assignments as $assignment) {
            $progress = PathProgress::forAssignment($assignment);

            if ($progress['status'] === 'Done') {
                continue;
            }

            $stillActive = Membership::query()
                ->withoutGlobalScopes()
                ->where('company_id', $assignment->company_id)
                ->where('user_id', $assignment->user_id)
                ->where('is_active', true)
                ->exists();

            if (! $stillActive) {
                continue;
            }

            $alreadySent = TrainingMessage::query()
                ->withoutGlobalScopes()
                ->where('assignment_id', $assignment->id)
                ->where('kind', TrainingMessage::KIND_REMINDER)
                ->exists();

            if ($alreadySent) {
                continue;
            }

            $this->sendReminder($assignment);
            $sent++;
        }

        return $sent;
    }

    private function send(Assignment $assignment, string $kind): void
    {
        $assignment->loadMissing(['user', 'learningPath.company']);

        $company = $assignment->learningPath->company;
        $user = $assignment->user;
        $pathUrl = route('companies.paths.show', [$company, $assignment->learning_path_id]);
        $due = $assignment->due_date?->toDateString();
        $emailBody = $this->emailBody($company, $assignment, $pathUrl, $due, $kind);
        $textBody = $this->textBody($company, $assignment, $pathUrl, $due, $kind);

        $this->sendEmail($assignment, $company, $user, $kind, $emailBody, $pathUrl);
        $this->sendText($assignment, $company, $user, $kind, $textBody);
    }

    private function sendEmail(
        Assignment $assignment,
        Company $company,
        User $user,
        string $kind,
        string $body,
        string $pathUrl,
    ): void {
        $mail = $kind === TrainingMessage::KIND_REMINDER
            ? new PathReminderMail($assignment, $pathUrl, $body)
            : new PathAssignedMail($assignment, $pathUrl, $body);

        Mail::to($user->email)->send($mail);

        TrainingMessage::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'assignment_id' => $assignment->id,
            'channel' => TrainingMessage::CHANNEL_EMAIL,
            'kind' => $kind,
            'recipient' => $user->email,
            'subject' => $mail->envelope()->subject,
            'body' => $body,
            'status' => TrainingMessage::STATUS_SENT,
        ]);
    }

    private function sendText(
        Assignment $assignment,
        Company $company,
        User $user,
        string $kind,
        string $body,
    ): void {
        $membership = Membership::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->first();
        $mobile = MobileNumber::normalize($membership?->mobile);
        $consent = TextConsent::query()
            ->withoutGlobalScopes()
            ->where('company_id', $company->id)
            ->where('user_id', $user->id)
            ->first();

        $skipReason = $this->textSkipReason($mobile, $consent);

        if ($skipReason !== null) {
            TrainingMessage::query()->withoutGlobalScopes()->create([
                'company_id' => $company->id,
                'user_id' => $user->id,
                'assignment_id' => $assignment->id,
                'channel' => TrainingMessage::CHANNEL_TEXT,
                'kind' => $kind,
                'recipient' => $mobile,
                'subject' => null,
                'body' => $body,
                'status' => TrainingMessage::STATUS_SKIPPED,
                'skip_reason' => $skipReason,
            ]);

            return;
        }

        Log::info('Text not sent. No provider is chosen.', [
            'company' => $company->name,
            'to' => $mobile,
            'body' => $body,
        ]);

        TrainingMessage::query()->withoutGlobalScopes()->create([
            'company_id' => $company->id,
            'user_id' => $user->id,
            'assignment_id' => $assignment->id,
            'channel' => TrainingMessage::CHANNEL_TEXT,
            'kind' => $kind,
            'recipient' => $mobile,
            'subject' => null,
            'body' => $body,
            'status' => TrainingMessage::STATUS_LOGGED,
        ]);
    }

    private function textSkipReason(?string $mobile, ?TextConsent $consent): ?string
    {
        if ($mobile === null) {
            return 'No mobile number is stored.';
        }

        if ($consent === null || $consent->agreed_at === null) {
            return 'The employee has not agreed to texts.';
        }

        if ($consent->stopped_at !== null) {
            return 'The employee stopped texts.';
        }

        return null;
    }

    private function emailBody(
        Company $company,
        Assignment $assignment,
        string $pathUrl,
        ?string $due,
        string $kind,
    ): string {
        $lines = [
            $company->name,
            '',
        ];

        if ($kind === TrainingMessage::KIND_REMINDER) {
            $lines[] = $assignment->learningPath->title.' is due soon.';
        } else {
            $lines[] = $assignment->learningPath->title.' is assigned to you.';
        }

        if ($due !== null) {
            $lines[] = 'Due '.$due.'.';
        }

        $lines[] = '';
        $lines[] = 'Open the path:';
        $lines[] = $pathUrl;
        $lines[] = '';
        $lines[] = 'This email does not include a password.';

        return implode("\n", $lines);
    }

    private function textBody(
        Company $company,
        Assignment $assignment,
        string $pathUrl,
        ?string $due,
        string $kind,
    ): string {
        $parts = [$company->name.':'];

        if ($kind === TrainingMessage::KIND_REMINDER) {
            $parts[] = $assignment->learningPath->title.' is due soon.';
        } else {
            $parts[] = $assignment->learningPath->title.' is assigned.';
        }

        if ($due !== null) {
            $parts[] = 'Due '.$due.'.';
        }

        $parts[] = 'Open '.$pathUrl;

        return implode(' ', $parts);
    }
}
