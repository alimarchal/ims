<?php

namespace App\Services\Messaging\Drivers;

use App\Models\Messaging\MessageOutbox;
use App\Services\Messaging\Contracts\ChannelDriver;
use App\Services\Messaging\SendResult;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Http;

/** Generic HTTP SMS gateway: url/body/headers come from .env with {to} {to_digits} {to_national} {message} {sender} placeholders. */
final class SmsHttpDriver implements ChannelDriver
{
    public function channel(): string
    {
        return 'sms';
    }

    public function mode(): string
    {
        return 'http';
    }

    public function isConfigured(): bool
    {
        return (string) config('messaging.sms.http.url') !== '';
    }

    public function send(MessageOutbox $message): SendResult
    {
        $cfg = (array) config('messaging.sms.http');
        $to = (string) $message->to_address;
        $digits = ltrim($to, '+');
        $national = str_starts_with($digits, '92') ? '0'.substr($digits, 2) : $digits;
        $sender = (string) config('messaging.sms.sender');
        $text = (string) $message->body;

        $fill = function (string $template, string $escape) use ($to, $digits, $national, $text, $sender): string {
            $esc = fn (string $v) => match ($escape) {
                'json' => substr((string) json_encode($v, JSON_UNESCAPED_UNICODE), 1, -1),
                'url' => rawurlencode($v),
                default => $v,
            };

            return strtr($template, ['{to}' => $esc($to), '{to_digits}' => $esc($digits), '{to_national}' => $esc($national), '{message}' => $esc($text), '{sender}' => $esc($sender)]);
        };

        $headers = json_decode((string) ($cfg['headers'] ?? ''), true);
        $headers = is_array($headers) ? $headers : [];
        $format = (string) ($cfg['body_format'] ?? 'json');
        $method = strtoupper((string) ($cfg['method'] ?? 'POST'));

        try {
            $req = Http::withHeaders($headers)->timeout((int) $cfg['timeout']);

            if ($format === 'query' || $method === 'GET') {
                $r = $req->send($method, $fill((string) $cfg['url'], 'url'));
            } elseif ($format === 'form') {
                parse_str($fill((string) $cfg['body'], 'url'), $form);
                $r = $req->asForm()->send($method, (string) $cfg['url'], ['form_params' => $form]);
            } else {
                $json = json_decode($fill((string) $cfg['body'], 'json'), true);
                $r = $req->asJson()->send($method, (string) $cfg['url'], ['json' => is_array($json) ? $json : []]);
            }
        } catch (ConnectionException) {
            return SendResult::retry('SMS gateway unreachable (offline?).');
        }

        [$lo, $hi] = array_pad(array_map('intval', explode('-', (string) ($cfg['success_status'] ?: '200-299'))), 2, null);
        $hi ??= $lo;

        if ($r->status() >= $lo && $r->status() <= $hi) {
            $path = (string) ($cfg['message_id_path'] ?? '');

            return SendResult::sent($path !== '' ? (string) Arr::get((array) $r->json(), $path, '') ?: null : null);
        }

        $error = 'SMS gateway HTTP '.$r->status();

        return ($r->status() === 429 || $r->serverError() || $r->status() === 408) ? SendResult::retry($error) : SendResult::failed($error);
    }
}
