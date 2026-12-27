<?php

namespace App\Http\Controllers;

use App\Models\Company;
use App\Models\TrainingMessage;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

class MessagesController extends Controller
{
    public function index(Request $request, Company $company): Response
    {
        abort_unless($request->user()?->can('manageTraining', $company), 404);

        return Inertia::render('companies/messages/index', [
            'company' => [
                'name' => $company->name,
                'subdomain' => $company->subdomain,
            ],
            'messages' => TrainingMessage::query()
                ->with('user:id,name,email')
                ->orderByDesc('id')
                ->get()
                ->map(fn (TrainingMessage $message) => [
                    'id' => $message->id,
                    'name' => $message->user->name,
                    'email' => $message->user->email,
                    'channel' => $message->channel === TrainingMessage::CHANNEL_TEXT ? 'Text' : 'Email',
                    'kind' => $message->kind === TrainingMessage::KIND_REMINDER ? 'Reminder' : 'Assigned',
                    'recipient' => $message->recipient,
                    'status' => $this->statusLabel($message),
                    'body' => $message->body,
                    'sent_at' => $message->created_at?->timezone(config('app.timezone'))->format('j M Y H:i'),
                ]),
        ]);
    }

    private function statusLabel(TrainingMessage $message): string
    {
        if ($message->status === TrainingMessage::STATUS_LOGGED) {
            return 'Logged. No text was sent.';
        }

        if ($message->status === TrainingMessage::STATUS_SKIPPED) {
            return $message->skip_reason ?? 'Not sent.';
        }

        return 'Sent';
    }
}
