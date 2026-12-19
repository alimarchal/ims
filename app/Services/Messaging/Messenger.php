<?php

namespace App\Services\Messaging;

use App\Models\Messaging\MessageOutbox;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Public entry point of the messaging module (contract in docs/design/module-contracts.md).
 * Implementation is being completed by the messaging module; signatures are final.
 */
class Messenger
{
    /**
     * Queue a templated message for a Student or Guardian.
     *
     * @param  array<string, scalar|null>  $vars  template placeholders (student_name, amount, ...)
     * @param  list<string>|null  $channels  null = per opt-in + reminder rule; otherwise only these channels (still consent checked)
     * @return list<MessageOutbox>
     */
    public function queue(string $templateKey, Model $recipientOwner, array $vars = [], ?array $channels = null, ?string $attachmentPath = null, ?CarbonInterface $at = null): array
    {
        return [];
    }

    /** wa.me click-to-chat link, built offline. */
    public function whatsappLink(string $phone, string $text): string
    {
        $digits = preg_replace('/\D+/', '', \App\Models\Student\ContactPoint::normalizePhone($phone));

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }
}
