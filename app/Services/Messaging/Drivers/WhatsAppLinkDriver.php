<?php

namespace App\Services\Messaging\Drivers;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\SendResult;

/** wa.me click-to-chat: built offline, a person presses Send in WhatsApp. The row stays queued until staff mark it sent. */
final class WhatsAppLinkDriver implements ChannelDriver
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function mode(): string
    {
        return 'link';
    }

    public function isConfigured(): bool
    {
        return true;
    }

    public function send(MessageOutbox $message): SendResult
    {
        return SendResult::manual();
    }
}
