<?php

namespace App\Services\Messaging;

use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\Drivers\EmailDriver;
use App\Services\Messaging\Drivers\SmsHttpDriver;
use App\Services\Messaging\Drivers\SmsLogDriver;
use App\Services\Messaging\Drivers\WhatsAppCloudDriver;
use App\Services\Messaging\Drivers\WhatsAppLinkDriver;

/** Picks the driver per channel from .env. `inapp` has no driver (rows are never created for it). */
final class ProviderRegistry
{
    public function driver(string $channel): ?ChannelDriver
    {
        return match ($channel) {
            'email' => new EmailDriver,
            'whatsapp' => $this->whatsapp(),
            'sms' => config('messaging.sms.driver') === 'http' && (string) config('messaging.sms.http.url') !== '' ? new SmsHttpDriver : new SmsLogDriver,
            default => null,
        };
    }

    public function whatsapp(): ChannelDriver
    {
        $cloud = new WhatsAppCloudDriver;

        return config('messaging.whatsapp.mode') === 'cloud' && $cloud->isConfigured() ? $cloud : new WhatsAppLinkDriver;
    }

    /** Configuration summary for the settings page: which keys exist, never their values. @return array<string, mixed> */
    public function status(): array
    {
        $has = fn (?string $v) => (string) $v !== '';
        $wa = config('messaging.whatsapp');
        $ai = config('messaging.ai');

        return [
            'email' => ['mode' => (string) config('mail.default'), 'real' => (new EmailDriver)->isConfigured(), 'from' => (string) config('mail.from.address')],
            'whatsapp' => [
                'mode' => $this->whatsapp()->mode(),
                'wanted' => (string) $wa['mode'],
                'real' => $this->whatsapp()->mode() === 'cloud',
                'keys' => ['WHATSAPP_PHONE_NUMBER_ID' => $has($wa['phone_number_id']), 'WHATSAPP_ACCESS_TOKEN' => $has($wa['access_token']),
                    'WHATSAPP_APP_SECRET' => $has($wa['app_secret']), 'WHATSAPP_VERIFY_TOKEN' => $has($wa['verify_token'])],
            ],
            'sms' => [
                'mode' => $this->driver('sms')->mode(),
                'real' => $this->driver('sms')->mode() === 'http',
                'keys' => ['SMS_HTTP_URL' => $has(config('messaging.sms.http.url'))],
            ],
            'ai' => ['mode' => $has($ai['api_key']) ? 'deepseek' : 'off', 'real' => $has($ai['api_key']), 'model' => (string) $ai['model'], 'keys' => ['DEEPSEEK_API_KEY' => $has($ai['api_key'])]],
        ];
    }
}
