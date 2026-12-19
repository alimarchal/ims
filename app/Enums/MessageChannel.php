<?php

namespace App\Enums;

/** Values of message_templates/message_outbox/reminder_rule_channels.channel (database CHECK constraint lists the same values). */
enum MessageChannel: string
{
    case Sms = 'sms';
    case Whatsapp = 'whatsapp';
    case Email = 'email';
    case Inapp = 'inapp';

    public function label(): string
    {
        return match ($this) {
            self::Sms => __('SMS'),
            self::Whatsapp => __('WhatsApp'),
            self::Email => __('E-mail'),
            self::Inapp => __('In-app'),
        };
    }

    /** @return list<string> */
    public static function values(): array
    {
        return array_column(self::cases(), 'value');
    }
}
