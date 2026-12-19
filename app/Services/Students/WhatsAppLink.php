<?php

namespace App\Services\Students;

/** wa.me click-to-chat link built offline (fallback when the messaging module is not installed). */
final class WhatsAppLink
{
    public static function make(string $phone, string $text): string
    {
        $e164 = ContactNormalizer::phone($phone) ?? $phone;

        return 'https://wa.me/'.ltrim($e164, '+').'?text='.rawurlencode($text);
    }
}
