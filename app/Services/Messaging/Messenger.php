<?php

namespace App\Services\Messaging;

use App\Models\Messaging\MessageOutbox;
use App\Models\Messaging\MessageTemplate;
use App\Models\Student\ContactPoint;
use App\Models\Student\Guardian;
use App\Models\Student\Student;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * Public entry point of the messaging module (contract: docs/design/module-contracts.md).
 *
 * Meta keys inside $vars (stripped before rendering): `_dedupe` (idempotency prefix, channel is appended), `_automated` (true =
 * subject to quiet hours and the daily cap), `_related` (['type' => 'student', 'id' => uuid] overrides the default), `_body` / `_subject`
 * (free text instead of the template body, used by announcements), `_created_by` (user id), `_extra` (array merged into payload),
 * `locale` ('en'|'ur').
 */
class Messenger
{
    /** @var array<string, string> */
    private array $branchNames = [];

    /**
     * Queue a templated message for a Student or Guardian. A channel is used only when the contact point has the matching opt-in;
     * otherwise a `skipped` row ("skipped: no consent") is logged. Quiet hours / daily cap are applied by the dispatcher.
     *
     * @param  array<string, scalar|null|array<mixed>>  $vars  template placeholders (student_name, amount, ...)
     * @param  list<string>|null  $channels  null = company default channels (per opt-in); otherwise only these channels
     * @return list<MessageOutbox>
     */
    public function queue(string $templateKey, Model $recipientOwner, array $vars = [], ?array $channels = null, ?string $attachmentPath = null, ?CarbonInterface $at = null): array
    {
        if (! $recipientOwner instanceof Student && ! $recipientOwner instanceof Guardian) {
            throw new InvalidArgumentException('Recipient must be a Student or Guardian.');
        }

        $companyId = (string) $recipientOwner->company_id;
        $branchId = $recipientOwner instanceof Student ? (string) $recipientOwner->branch_id : null;

        return app(CurrentTenant::class)->runAs($companyId, null, fn () => $this->build($templateKey, $recipientOwner, $companyId, $branchId, $vars, $channels, $attachmentPath, $at));
    }

    /** wa.me click-to-chat link, built offline. */
    public function whatsappLink(string $phone, string $text): string
    {
        $digits = ltrim(ContactPoint::normalizePhone($phone), '+');

        return 'https://wa.me/'.$digits.'?text='.rawurlencode($text);
    }

    /**
     * Queue one already-rendered message to an address (test sends, weekly summary). Respects nothing but the address format.
     *
     * @param  array<string, mixed>  $payload
     */
    public function queueRaw(string $companyId, ?string $branchId, string $channel, string $address, ?string $subject, string $body, array $payload = [], ?string $dedupe = null, ?string $createdBy = null, ?string $templateKey = null, ?CarbonInterface $at = null): ?MessageOutbox
    {
        return app(CurrentTenant::class)->runAs($companyId, null, fn () => $this->insert($companyId, $branchId, $channel, $address, $subject, $body, 'queued', null, $payload, $dedupe, null, null, null, $templateKey, $at, $createdBy));
    }

    /** Render a template for a channel (falls back to English, then to any locale). @return array{subject: ?string, body: string, locale: string}|null */
    public function renderTemplate(string $companyId, string $key, string $channel, string $locale, array $vars): ?array
    {
        $t = $this->findTemplate($companyId, $key, $channel, $locale);

        if ($t === null) {
            return null;
        }

        return ['subject' => $t->subject !== null ? TemplateRenderer::render($t->subject, $vars) : null, 'body' => TemplateRenderer::render($t->body, $vars), 'locale' => $t->locale, 'raw' => $t->body];
    }

    private function findTemplate(string $companyId, string $key, string $channel, string $locale): ?MessageTemplate
    {
        TemplateDefaults::ensure($companyId);

        $rows = MessageTemplate::query()->where('key', $key)->where('channel', $channel)->where('is_active', true)->get()->keyBy('locale');

        return $rows[$locale] ?? $rows['en'] ?? $rows->first();
    }

    /** @return list<MessageOutbox> */
    private function build(string $key, Model $owner, string $companyId, ?string $branchId, array $vars, ?array $channels, ?string $attachment, ?CarbonInterface $at): array
    {
        $meta = [];
        foreach (['_dedupe', '_automated', '_related', '_body', '_subject', '_created_by', '_extra'] as $m) {
            $meta[$m] = $vars[$m] ?? null;
            unset($vars[$m]);
        }

        $explicit = $channels !== null;
        $channels = array_values(array_intersect($channels ?? MessagingSettings::defaultChannels($companyId), ['sms', 'whatsapp', 'email']));
        $locale = ($vars['locale'] ?? null) === 'ur' || (($vars['locale'] ?? null) === null && MessagingSettings::defaultLocale($companyId) === 'ur') ? 'ur' : 'en';

        $vars += [
            'student_name' => $owner instanceof Student ? trim($owner->first_name.' '.$owner->last_name) : (string) $owner->name,
            'institute' => $this->companyName($companyId),
            'branch' => $branchId ? $this->branchName($companyId, $branchId) : '',
        ];

        $related = $meta['_related'] ?? ['type' => $owner instanceof Student ? 'student' : 'guardian', 'id' => (string) $owner->getKey()];
        $own = ContactPoint::query()->where($owner instanceof Student ? 'student_id' : 'guardian_id', $owner->getKey())->where('is_active', true)->get();
        $guardianContacts = null;
        $made = [];

        foreach ($channels as $channel) {
            $contact = $this->pick($own, $channel);
            $viaGuardian = false;

            if ($contact === null && $owner instanceof Student) {
                $guardianContacts ??= ContactPoint::query()->whereIn('guardian_id', DB::table('student_guardians')->where('company_id', $companyId)->where('student_id', $owner->getKey())->orderByDesc('is_primary')->pluck('guardian_id'))->where('is_active', true)->get();
                $contact = $this->pick($guardianContacts, $channel);
                $viaGuardian = $contact !== null;
            }

            $dedupe = $meta['_dedupe'] ? Str::limit($meta['_dedupe'], 100, '').':'.$channel : null;

            if ($contact === null) {
                if ($explicit || $channel === $channels[0]) {
                    $row = $this->insertSafe($companyId, $branchId, $channel, '-', null, null, 'skipped', 'skipped: no consent', ['vars' => $this->publicVars($vars), 'automated' => (bool) $meta['_automated']], $dedupe, $related, null, $attachment, $key, $at, $meta['_created_by']);
                    $row && $made[] = $row;
                }

                continue;
            }

            $tpl = $this->findTemplate($companyId, $key, $channel, $locale);

            if ($tpl === null && $meta['_body'] === null) {
                $row = $this->insertSafe($companyId, $branchId, $channel, $this->address($contact), null, null, 'skipped', 'skipped: no template', ['automated' => (bool) $meta['_automated']], $dedupe, $related, null, $attachment, $key, $at, $meta['_created_by']);
                $row && $made[] = $row;

                continue;
            }

            $body = $meta['_body'] !== null ? TemplateRenderer::render((string) $meta['_body'], $vars) : TemplateRenderer::render($tpl->body, $vars);
            $subject = $channel === 'email' ? ($meta['_subject'] !== null ? TemplateRenderer::render((string) $meta['_subject'], $vars) : ($tpl?->subject !== null ? TemplateRenderer::render($tpl->subject, $vars) : null)) : null;
            $payload = ['locale' => $tpl?->locale ?? $locale, 'vars' => $this->publicVars($vars), 'template_body' => $meta['_body'] !== null ? null : $tpl?->body,
                'automated' => (bool) $meta['_automated'], 'via' => $viaGuardian ? 'guardian' : 'self'] + (is_array($meta['_extra']) ? $meta['_extra'] : []);

            $row = $this->insertSafe($companyId, $branchId, $channel, $this->address($contact), $subject, $body, 'queued', null, $payload, $dedupe, $related, $tpl?->getKey(), $attachment, $key, $at, $meta['_created_by']);
            $row && $made[] = $row;
        }

        return $made;
    }

    /** Only scalars survive into the stored payload (rendering input for the cloud driver). @return array<string, scalar|null> */
    private function publicVars(array $vars): array
    {
        return array_filter($vars, fn ($v) => is_scalar($v) || $v === null);
    }

    /** First consenting, usable contact point of a channel: primary first. */
    private function pick($contacts, string $channel): ?ContactPoint
    {
        $kind = $channel === 'email' ? 'email' : 'mobile';
        $flag = $channel.'_opt_in';

        return $contacts->filter(fn (ContactPoint $c) => $c->kind->value === $kind && $c->{$flag})->sortByDesc('is_primary')->first();
    }

    private function address(ContactPoint $c): string
    {
        return $c->kind->value === 'email' ? mb_strtolower($c->value) : ContactPoint::normalizePhone($c->value);
    }

    private function insertSafe(string $companyId, ?string $branchId, string $channel, string $to, ?string $subject, ?string $body, string $status, ?string $error, array $payload, ?string $dedupe, ?array $related, ?string $templateId, ?string $attachment, ?string $key, ?CarbonInterface $at, mixed $createdBy): ?MessageOutbox
    {
        return $this->insert($companyId, $branchId, $channel, $to, $subject, $body, $status, $error, $payload, $dedupe, $related['type'] ?? null, $related['id'] ?? null, $templateId, $key, $at, $createdBy, $attachment);
    }

    private function insert(string $companyId, ?string $branchId, string $channel, string $to, ?string $subject, ?string $body, string $status, ?string $error, array $payload, ?string $dedupe, ?string $relatedType, ?string $relatedId, ?string $templateId, ?string $templateKey, ?CarbonInterface $at, mixed $createdBy, ?string $attachment = null): ?MessageOutbox
    {
        if ($dedupe !== null && MessageOutbox::query()->where('dedupe_key', $dedupe)->exists()) {
            return null;
        }

        $row = new MessageOutbox;
        $row->forceFill([
            'id' => (string) Str::uuid7(),
            'branch_id' => $branchId,
            'channel' => $channel,
            'to_address' => mb_substr($to, 0, 190),
            'template_id' => $templateId,
            'template_key' => $templateKey,
            'payload' => $payload,
            'subject' => $subject !== null ? mb_substr($subject, 0, 200) : null,
            'body' => $body,
            'status' => $status,
            'error' => $error,
            'attempts' => 0,
            'scheduled_at' => $at ?? now(),
            'related_type' => $relatedType,
            'related_id' => $relatedId,
            'dedupe_key' => $dedupe,
            'attachment_path' => $attachment,
            'created_by' => $createdBy !== null ? (int) $createdBy : null,
        ]);

        try {
            $row->save();
        } catch (UniqueConstraintViolationException) {
            return null; // a parallel run created the same reminder: idempotent
        }

        return $row;
    }

    private function companyName(string $companyId): string
    {
        return (string) (DB::table('companies')->where('id', $companyId)->value('short_name') ?: DB::table('companies')->where('id', $companyId)->value('name'));
    }

    private function branchName(string $companyId, string $branchId): string
    {
        return $this->branchNames[$branchId] ??= (string) DB::table('branches')->where('company_id', $companyId)->where('id', $branchId)->value('name');
    }
}
