<?php

namespace App\Mail;

use App\Models\Company;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ModuleCongratsMail extends Mailable
{
    use Queueable, SerializesModels;

    public function __construct(
        public Company $company,
        public int $pack,
        public string $emailHtml,
        public string $text,
        public string $sheetPdf,
        public string $sheetName,
        public string $policyPdf,
        public string $policyName,
    ) {}

    public function envelope(): Envelope
    {
        $replyTo = [];
        $contact = $this->company->contact_email;

        if (is_string($contact) && $contact !== '') {
            $replyTo[] = new Address($contact, $this->company->name);
        }

        return new Envelope(
            subject: 'You made it through Module '.$this->pack,
            replyTo: $replyTo,
        );
    }

    public function content(): Content
    {
        return new Content(
            htmlString: $this->emailHtml,
            text: 'mail.module-congrats',
            with: ['body' => $this->text],
        );
    }

    /**
     * @return list<Attachment>
     */
    public function attachments(): array
    {
        return [
            Attachment::fromData(fn () => $this->sheetPdf, $this->sheetName)
                ->withMime('application/pdf'),
            Attachment::fromData(fn () => $this->policyPdf, $this->policyName)
                ->withMime('application/pdf'),
        ];
    }
}
