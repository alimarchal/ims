<?php

namespace App\Services\Messaging\Drivers;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\SendResult;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Storage;

/** E-mail through the Laravel mailer configured in .env (MAIL_*). With the default `log` mailer nothing leaves the machine. */
final class EmailDriver implements ChannelDriver
{
    public function channel(): string
    {
        return 'email';
    }

    public function mode(): string
    {
        return (string) config('mail.default');
    }

    public function isConfigured(): bool
    {
        return ! in_array(config('mail.default'), ['log', 'array', null], true);
    }

    public function send(MessageOutbox $message): SendResult
    {
        if (! filter_var($message->to_address, FILTER_VALIDATE_EMAIL)) {
            return SendResult::failed('Invalid e-mail address.');
        }

        $rtl = ($message->payload['locale'] ?? 'en') === 'ur';
        $html = '<div'.($rtl ? ' dir="rtl" style="text-align:right;font-family:Tahoma,Arial,sans-serif"' : ' style="font-family:Arial,sans-serif"').'>'
            .nl2br(e((string) $message->body)).'</div>';
        $attachment = $message->attachment_path;

        try {
            Mail::html($html, function ($m) use ($message, $attachment): void {
                $m->to($message->to_address)->subject((string) ($message->subject ?: config('app.name')));

                if ($attachment && Storage::disk('local')->exists($attachment)) {
                    $m->attach(Storage::disk('local')->path($attachment));
                }
            });
        } catch (\Throwable $e) {
            return SendResult::retry(class_basename($e).': '.mb_substr($e->getMessage(), 0, 300));
        }

        return SendResult::sent();
    }
}
