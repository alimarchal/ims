<?php

namespace App\Mail\Certificates;

use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;

/** "Certificates issued today" for the institute's configured recipients (replaces the legacy hard-coded mail). */
class DailyDigestMail extends Mailable
{
    /** @param list<array<string, mixed>> $rows */
    public function __construct(public readonly string $institute, public readonly string $date, public readonly array $rows) {}

    public function envelope(): Envelope
    {
        return new Envelope(subject: __('Certificates issued on :date - :institute', ['date' => $this->date, 'institute' => $this->institute]));
    }

    public function content(): Content
    {
        return new Content(view: 'mail.certificates.daily-digest');
    }
}
