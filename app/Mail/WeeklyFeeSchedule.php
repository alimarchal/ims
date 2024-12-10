<?php

namespace App\Mail;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Mail\Mailables\Attachment; // Import the Attachment class
use Illuminate\Mail\Mailable;
use Illuminate\Mail\Mailables\Content;
use Illuminate\Mail\Mailables\Envelope;
use Illuminate\Queue\SerializesModels;

class WeeklyFeeSchedule extends Mailable
{
    use Queueable, SerializesModels;

    public $students_data;
    public $total_fee_amount;
    public $total_fee_amount_after_due;

    public function __construct($students_data, $total_fee_amount, $total_fee_amount_after_due)
    {
        $this->students_data = $students_data;
        $this->total_fee_amount = $total_fee_amount;
        $this->total_fee_amount_after_due = $total_fee_amount_after_due;
    }

    /**
     * Get the message envelope.
     */
    public function envelope(): Envelope
    {
        return new Envelope(
            subject: 'Fortnightly Fee Schedule In Institute Management System (IMS)',
        );
    }

    /**
     * Get the message content definition.
     */
    public function content(): Content
    {
        return new Content(
            markdown: 'mail.weekly.feeschedule',
        );
    }

    /**
     * Get the attachments for the message.
     *
     * @return array<int, \Illuminate\Mail\Mailables\Attachment>
     */
    public function attachments(): array
    {
        return [
//            Attachment::fromPath(public_path('path/to/your/attachment.pdf')), // Update the path to your attachment
//            Attachment::fromPath(storage_path('app/public/weekly_fee_schedule/12OCT2024.pdf')), // Update the path to your attachment
        ];
    }
}
