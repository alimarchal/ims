<?php

namespace App\Services\Messaging\Contracts;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\SendResult;

interface ChannelDriver
{
    public function channel(): string;

    /** Driver in use, e.g. link|cloud|log|http|mailer name. */
    public function mode(): string;

    /** Can this driver deliver for real (keys present)? */
    public function isConfigured(): bool;

    public function send(MessageOutbox $message): SendResult;
}
