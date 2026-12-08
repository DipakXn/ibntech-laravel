<?php

namespace App\Mail;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

class QueueBacklogAlertMail extends Mailable
{
    public function __construct(
        public string $connection,
        public string $queue,
        public int $size,
        public int $threshold,
        public string $monitorUrl,
    ) {}

    public function envelope(): Envelope
    {
        $appName = (string) config('app.name', 'Application');

        return new Envelope(
            subject: '['.$appName.'] Queue backlog threshold exceeded',
        );
    }

    public function content(): Content
    {
        return new Content(
            html: 'emails.queue.busy-alert',
            text: 'emails.queue.busy-alert-text',
        );
    }

    public function attachments(): array
    {
        return [];
    }
}