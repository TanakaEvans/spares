<?php

namespace App\Mail;

use App\Services\SettingsService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Address;
use Illuminate\Mail\Mailables\Attachment;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

/**
 * The one outgoing-document email. Every document type (invoice, quote,
 * statement, PO…) sends through this: shared layout, identity, optional
 * PDF attachment. Queued with retry (architecture.md queue rules).
 */
class DocumentMail extends Mailable implements ShouldQueue
{
    use Queueable, SerializesModels;

    public int $tries = 3;

    public function __construct(
        public readonly string $subjectLine,
        public readonly string $heading,
        public readonly string $bodyText,
        public readonly array $identity,
        public readonly ?string $pdfBase64 = null, // a queued job is stored as text
        public readonly ?string $pdfFilename = null,
    ) {
        $this->onQueue('emails');
    }

    public function envelope(): Envelope
    {
        // Sent from an address that is allowed to send; answers go to the shop.
        $settings = app(SettingsService::class);
        $address = $settings->get('comms.email_from_address') ?: config('mail.from.address');
        $shop = $this->identity['trading_name'] ?? null ?: ($this->identity['name'] ?? null);
        $name = $settings->get('comms.email_from_name') ?: ($shop ?: config('mail.from.name'));
        $reply = $this->identity['email'] ?? null;

        return new Envelope(
            from: new Address($address, $name),
            replyTo: $reply && filter_var($reply, FILTER_VALIDATE_EMAIL) ? [new Address($reply, (string) $shop)] : [],
            subject: $this->subjectLine,
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.document',
            with: [
                'heading' => $this->heading,
                'bodyText' => $this->bodyText,
                'identity' => $this->identity,
            ],
        );
    }

    public function attachments(): array
    {
        if ($this->pdfBase64 === null) {
            return [];
        }

        return [
            Attachment::fromData(fn () => base64_decode($this->pdfBase64), $this->pdfFilename ?? 'document.pdf')
                ->withMime('application/pdf'),
        ];
    }
}
