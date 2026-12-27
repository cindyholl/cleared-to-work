<?php

namespace App\Mail;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class SignedPolicyCopyMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Company $company,
        public string $learnerName,
        public string $policyTitle,
        public string $policyPdf,
        public string $policyName,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: $this->learnerName.' signed '.$this->policyTitle,
        );
    }

    public function content(): Content
    {
        return new Content(
            text: 'mail.signed-policy-copy',
            with: [
                'companyName' => $this->company->name,
                'learnerName' => $this->learnerName,
                'policyTitle' => $this->policyTitle,
            ],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->policyPdf, $this->policyName)
                ->withMime('application/pdf'),
        ];
    }
}
