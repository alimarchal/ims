<?php

namespace App\Services\Messaging\Drivers;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\SendResult;
use Illuminate\Support\Facades\Log;

/** SMS "log" driver: nothing leaves the machine, no number or text is written to the log (only a count/length). */
final class SmsLogDriver implements ChannelDriver
{
    public function channel(): string
    {
        return 'sms';
    }

    public function mode(): string
    {
        return 'log';
    }

    public function isConfigured(): bool
    {
        return false;
    }

    public function send(MessageOutbox $message): SendResult
    {
        Log::info('sms(log driver): message accepted', ['outbox' => $message->id, 'chars' => mb_strlen((string) $message->body)]);

        return SendResult::sent('log:'.$message->id);
    }
}
