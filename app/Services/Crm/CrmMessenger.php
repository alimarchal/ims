<?php

namespace App\Services\Crm;

use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Models\Messaging\MessageOutbox;
use App\Models\Student\Student;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\TemplateRenderer;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;

/**
 * Sends free-text / templated messages to people the Messenger contract does not cover (leads, marketing contacts) and delegates students to
 * Messenger::queue. Consent is checked HERE for leads and contacts (a channel needs its flag, and `opted_out_at` blocks everything);
 * for students Messenger applies the contact-point opt-ins itself. Every result is reported, never silently dropped.
 *
 * @phpstan-type Result array{channel: string, status: 'queued'|'skipped', reason: ?string, address: string, outbox: ?MessageOutbox}
 */
final class CrmMessenger
{
    public function __construct(private readonly Messenger $messenger) {}

    /**
     * @param  list<string>  $channels
     * @param  array<string, mixed>  $vars  placeholders for the body
     * @return list<array{channel: string, status: string, reason: ?string, address: string, outbox: ?MessageOutbox}>
     */
    public function send(Model $to, array $channels, string $body, ?string $subject, string $locale, array $vars, string $dedupe, ?int $createdBy, ?CarbonInterface $at = null, bool $automated = true, ?string $templateKey = null): array
    {
        $channels = array_values(array_intersect($channels, ['sms', 'whatsapp', 'email']));

        if ($to instanceof Student) {
            $rows = $this->messenger->queue('announcement', $to, $vars + ['locale' => $locale, '_body' => $body, '_subject' => $subject, '_dedupe' => $dedupe, '_automated' => $automated, '_created_by' => $createdBy, 'message' => $body], $channels, null, $at);

            return array_map(fn (MessageOutbox $o) => [
                'channel' => $o->channel->value, 'status' => $o->status->value === 'skipped' ? 'skipped' : 'queued', 'reason' => $o->status->value === 'skipped' ? 'no consent' : null,
                'address' => (string) $o->to_address, 'outbox' => $o->status->value === 'skipped' ? null : $o,
            ], $rows);
        }

        if (! $to instanceof Lead && ! $to instanceof MarketingContact) {
            throw new \InvalidArgumentException('Recipient must be a Student, Lead or MarketingContact.');
        }

        $vars += ['student_name' => $to->name];
        $text = TemplateRenderer::render($body, $vars);
        $subj = $subject !== null ? TemplateRenderer::render($subject, $vars) : null;
        $out = [];

        foreach ($channels as $channel) {
            [$address, $reason] = $this->address($to, $channel);

            if ($address === null) {
                $out[] = ['channel' => $channel, 'status' => 'skipped', 'reason' => $reason, 'address' => '-', 'outbox' => null];

                continue;
            }

            $row = $this->messenger->queueRaw((string) $to->company_id, $to->branch_id ? (string) $to->branch_id : null, $channel, $address, $channel === 'email' ? ($subj ?: 'Message') : null, $text,
                ['locale' => $locale, 'automated' => $automated, 'vars' => array_filter($vars, 'is_scalar'), 'template_body' => $body, 'crm' => class_basename($to)], $dedupe.':'.$channel, $createdBy, $templateKey, $at);

            $out[] = $row === null
                ? ['channel' => $channel, 'status' => 'skipped', 'reason' => 'duplicate', 'address' => $address, 'outbox' => null]
                : ['channel' => $channel, 'status' => 'queued', 'reason' => null, 'address' => $address, 'outbox' => $row];
        }

        return $out;
    }

    /** Address to use for a channel, or [null, reason]. */
    public function address(Lead|MarketingContact $to, string $channel): array
    {
        if ($to->opted_out_at !== null) {
            return [null, 'opted out'];
        }

        $flag = $to instanceof Lead ? 'consent_'.$channel : $channel.'_consent';

        if (! $to->{$flag}) {
            return [null, 'no consent'];
        }

        if ($channel === 'email') {
            return $to->email ? [mb_strtolower($to->email), null] : [null, 'no e-mail address'];
        }

        return $to->phone ? [$to->phone, null] : [null, 'no phone number'];
    }
}
