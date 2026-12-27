<?php

namespace App\Mail;

use App\Models\Assignment;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class PathReminderMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Assignment $assignment,
        public string $pathUrl,
        public string $body,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = [];
        $contact = $this->assignment->learningPath->company->contact_email ?? null;

        if (is_string($contact) && $contact !== '') {
            $replyTo[] = new Address($contact, $this->assignment->learningPath->company->name);
        }

        return new Envelope(
            subject: $this->assignment->learningPath->company->name.': reminder for '.$this->assignment->learningPath->title,
            replyTo: $replyTo,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.path-reminder',
        );
    }
}
