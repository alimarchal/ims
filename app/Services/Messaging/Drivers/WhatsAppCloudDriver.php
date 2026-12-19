<?php

namespace App\Services\Messaging\Drivers;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\MessagingSettings;
use App\Services\Messaging\SendResult;
use App\Services\Messaging\TemplateRenderer;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;

/**
 * Meta WhatsApp Cloud API. Business-initiated messages must be approved TEMPLATES: the local template body is the source of the
 * parameter order ({{1}}, {{2}} ... follow the order of first appearance of the {placeholders}); the Meta template name is
 * settings `messaging.wa_templates.{key}` or `ims_{key}`. Secrets come from .env only.
 */
final class WhatsAppCloudDriver implements ChannelDriver
{
    public function channel(): string
    {
        return 'whatsapp';
    }

    public function mode(): string
    {
        return 'cloud';
    }

    public function isConfigured(): bool
    {
        return (string) config('messaging.whatsapp.phone_number_id') !== '' && (string) config('messaging.whatsapp.access_token') !== '';
    }

    public function send(MessageOutbox $message): SendResult
    {
        $cfg = config('messaging.whatsapp');
        $payload = (array) $message->payload;
        $key = (string) ($message->template_key ?? 'announcement');
        $locale = ($payload['locale'] ?? 'en') === 'ur' ? 'ur' : 'en';
        $names = (array) MessagingSettings::get('wa_templates', [], $message->company_id);
        $name = (string) ($names[$key] ?? 'ims_'.$key);
        $source = (string) ($payload['template_body'] ?? $message->body);
        $vars = (array) ($payload['vars'] ?? []);
        $params = array_map(fn (string $p) => ['type' => 'text', 'text' => mb_substr(str_replace(["\n", "\t"], ' ', (string) ($vars[$p] ?? '-')) ?: '-', 0, 900)], TemplateRenderer::placeholders($source));

        $body = [
            'messaging_product' => 'whatsapp',
            'recipient_type' => 'individual',
            'to' => ltrim((string) $message->to_address, '+'),
            'type' => 'template',
            'template' => [
                'name' => $name,
                'language' => ['code' => $cfg['template_language'][$locale] ?? $locale],
                'components' => $params ? [['type' => 'body', 'parameters' => $params]] : [],
            ],
        ];

        try {
            $r = Http::withToken((string) $cfg['access_token'])->acceptJson()->asJson()->timeout((int) $cfg['timeout'])
                ->post(rtrim((string) $cfg['base_url'], '/').'/'.$cfg['api_version'].'/'.$cfg['phone_number_id'].'/messages', $body);
        } catch (ConnectionException) {
            return SendResult::retry('WhatsApp API unreachable (offline?).');
        }

        if ($r->successful() && ($id = $r->json('messages.0.id'))) {
            return SendResult::sent((string) $id);
        }

        $code = (int) $r->json('error.code', 0);
        $text = str_replace((string) $cfg['access_token'], '***', (string) $r->json('error.message', 'HTTP '.$r->status()));
        $text = 'WhatsApp '.$code.': '.mb_substr($text, 0, 300);

        // rate limits / temporary outage retry, everything else (bad number, unapproved template, token) is permanent
        return ($r->status() === 429 || $r->serverError() || in_array($code, [4, 80007, 130429, 131016, 131048, 131056, 133004, 133016, 1, 2], true))
            ? SendResult::retry($text) : SendResult::failed($text);
    }
}
