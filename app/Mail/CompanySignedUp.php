<?php

namespace App\Mail;

use App\Models\Company;
use App\Models\User;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class CompanySignedUp extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Company $company,
        public User $admin,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'New ClearedToWork company: '.$this->company->name,
            replyTo: [
                new Address($this->admin->email, $this->admin->name),
            ],
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.company-signed-up',
        );
    }
}
