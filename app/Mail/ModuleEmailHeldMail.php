<?php

namespace App\Mail;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ModuleEmailHeldMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  list<string>  $missing
     */
    public function __construct(
        public Company $company,
        public string $learnerName,
        public int $pack,
        public array $missing,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->company->name.': a module email is waiting',
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.module-email-held',
            with: [
                'companyName' => $this->company->name,
                'learnerName' => $this->learnerName,
                'pack' => $this->pack,
                'missing' => $this->missing,
            ],
        );
    }
}
