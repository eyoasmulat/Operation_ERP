<?php

namespace App\Mail;

use App\Services\ExecutiveDigest\ExecutiveDigestChartRenderer;
use Illuminate\Bus\Queueable;
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class ExecutiveDigestMail extends Mailable
{
    use Queueable, SerializesModels;

    /**
     * @param  array<string, mixed>  $snapshot
     */
    public function __construct(
        public readonly array $snapshot,
        public readonly bool $isTest = false,
    ) {}

    public function envelope(): Envelope
    {
        return new Envelope(
            subject: ($this->isTest ? '[TEST] ' : '').'Executive Awareness Digest — '.($this->snapshot['report_date'] ?? now()->toDateString()),
        );
    }

    public function content(): Content
    {
        return new Content(
            view: 'mail.executive-digest',
            text: 'mail.executive-digest-text',
            with: [
                'charts' => app(ExecutiveDigestChartRenderer::class)->renderAll($this->snapshot),
            ],
        );
    }
}
