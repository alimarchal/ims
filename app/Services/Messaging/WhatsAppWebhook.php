<?php

namespace App\Services\Messaging;

use App\Models\Student\ContactPoint;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

/**
 * Meta webhook: GET verification handshake, X-Hub-Signature-256 check (HMAC-SHA256 of the raw body with WHATSAPP_APP_SECRET), delivery
 * statuses (sent/delivered/read/failed, never moving backwards) and STOP/START keywords that switch WhatsApp consent off/on for the
 * number. Idempotent through messaging_webhook_events.
 */
final class WhatsAppWebhook
{
    private const RANK = ['queued' => 0, 'sent' => 1, 'delivered' => 2, 'read' => 3];

    public function __construct(private readonly CurrentTenant $tenant) {}

    public function verifySignature(string $rawBody, ?string $header): bool
    {
        $secret = (string) config('messaging.whatsapp.app_secret');

        if ($secret === '' || $header === null || ! str_starts_with($header, 'sha256=')) {
            return false;
        }

        return hash_equals(hash_hmac('sha256', $rawBody, $secret), substr($header, 7));
    }

    public function verifyToken(?string $given): bool
    {
        $token = (string) config('messaging.whatsapp.verify_token');

        return $token !== '' && $given !== null && hash_equals($token, $given);
    }

    /** @return array{statuses: int, optouts: int, optins: int, duplicates: int} */
    public function handle(array $payload): array
    {
        $out = ['statuses' => 0, 'optouts' => 0, 'optins' => 0, 'duplicates' => 0];

        foreach ((array) ($payload['entry'] ?? []) as $entry) {
            foreach ((array) ($entry['changes'] ?? []) as $change) {
                $value = (array) ($change['value'] ?? []);

                foreach ((array) ($value['statuses'] ?? []) as $s) {
                    $r = $this->status((array) $s);
                    $r === 'dup' ? $out['duplicates']++ : ($r === 'ok' ? $out['statuses']++ : null);
                }

                foreach ((array) ($value['messages'] ?? []) as $m) {
                    $r = $this->inbound((array) $m);
                    match ($r) {
                        'dup' => $out['duplicates']++, 'out' => $out['optouts']++, 'in' => $out['optins']++, default => null
                    };
                }
            }
        }

        return $out;
    }

    private function claim(string $kind, string $key): bool
    {
        return DB::table('messaging_webhook_events')->insertOrIgnore(['event_key' => hash('sha256', $key), 'kind' => $kind, 'received_at' => now()]) === 1;
    }

    private function status(array $s): string
    {
        $id = (string) ($s['id'] ?? '');
        $status = strtolower((string) ($s['status'] ?? ''));

        if ($id === '' || ! in_array($status, ['sent', 'delivered', 'read', 'failed'], true)) {
            return 'ignored';
        }

        if (! $this->claim('status', "status|$id|$status|".($s['timestamp'] ?? ''))) {
            return 'dup';
        }

        $at = isset($s['timestamp']) && is_numeric($s['timestamp']) ? Carbon::createFromTimestamp((int) $s['timestamp']) : now();

        $this->tenant->withoutTenancy(function () use ($id, $status, $at, $s): void {
            $row = DB::table('message_outbox')->where('provider_message_id', $id)->where('channel', 'whatsapp')->first(['id', 'status', 'delivered_at', 'read_at']);

            if ($row === null) {
                return;
            }

            $u = ['updated_at' => now()];

            if ($status === 'failed') {
                if ($row->delivered_at === null && $row->read_at === null) {
                    $err = (array) (($s['errors'][0] ?? null) ?: []);
                    $u += ['status' => 'failed', 'error' => mb_substr('WhatsApp '.($err['code'] ?? '').': '.($err['title'] ?? $err['message'] ?? 'delivery failed'), 0, 480)];
                }
            } else {
                $u += $status === 'read' ? ['read_at' => $at, 'delivered_at' => $row->delivered_at ?? $at] : ($status === 'delivered' ? ['delivered_at' => $row->delivered_at ?? $at] : []);
            }

            DB::table('message_outbox')->where('id', $row->id)->update($u);
        });

        return 'ok';
    }

    private function inbound(array $m): string
    {
        $from = (string) ($m['from'] ?? '');
        $text = (string) ($m['text']['body'] ?? $m['button']['text'] ?? '');

        if ($from === '' || $text === '') {
            return 'ignored';
        }

        if (! $this->claim('inbound', 'in|'.($m['id'] ?? $from.$text.($m['timestamp'] ?? '')))) {
            return 'dup';
        }

        $norm = mb_strtoupper(trim(preg_replace('/[^\p{L}\p{N}\s]/u', '', $text) ?? ''));
        $isOut = in_array($norm, array_map('mb_strtoupper', (array) config('messaging.whatsapp.opt_out_keywords')), true);
        $isIn = ! $isOut && in_array($norm, array_map('mb_strtoupper', (array) config('messaging.whatsapp.opt_in_keywords')), true);

        if (! $isOut && ! $isIn) {
            return 'ignored';
        }

        $e164 = ContactPoint::normalizePhone('+'.preg_replace('/\D+/', '', $from));
        $this->tenant->withoutTenancy(fn () => DB::table('contact_points')->where('value', $e164)->update(['whatsapp_opt_in' => $isIn, 'updated_at' => now()]));

        return $isOut ? 'out' : 'in';
    }
}
