<?php

namespace App\Services\Online;

use App\Models\Crm\Lead;
use App\Notifications\ImsNotification;
use App\Services\Crm\CrmMessenger;
use App\Services\Messaging\MessagingSettings;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * Auto-replies to applicants (through the CRM messenger, so consent on the inquiry decides the channels: nothing goes to someone who did
 * not tick the WhatsApp / SMS box or who opted out) and the in-app note to staff of the branch. Never throws: a message problem must not
 * undo a saved registration.
 */
final class OnlineMessages
{
    public function __construct(private readonly CrmMessenger $messenger, private readonly Notifier $notifier, private readonly CurrentTenant $tenant) {}

    /** @param  array<string, string>  $vars */
    public function toApplicant(string $template, ?string $leadId, string $companyId, string $branchId, string $locale, array $vars, string $dedupe): int
    {
        if ($leadId === null) {
            return 0;
        }

        $config = OnlineSettings::for($companyId, $branchId);
        if (! $config['auto_reply']) {
            return 0;
        }

        try {
            return $this->tenant->runAs($companyId, $branchId, function () use ($template, $leadId, $companyId, $branchId, $locale, $vars, $dedupe, $config): int {
                $lead = Lead::query()->find($leadId);
                if ($lead === null) {
                    return 0;
                }

                $body = (string) ($config['templates'][$template][$locale] ?? $config['templates'][$template]['en'] ?? '');
                if (trim($body) === '') {
                    return 0;
                }

                $vars += self::placeVars($companyId, $branchId) + ['name' => $lead->name];
                $rows = $this->messenger->send($lead, ['whatsapp', 'sms', 'email'], $body, (string) ($vars['institute'] ?? 'Message'), $locale, $vars, 'online:'.$dedupe, null, null, true);

                return count(array_filter($rows, fn ($r) => $r['status'] === 'queued'));
            });
        } catch (Throwable $e) {
            Log::warning('online auto-reply failed', ['template' => $template, 'error' => $e->getMessage()]);

            return 0;
        }
    }

    public function toStaff(string $companyId, string $branchId, string $title, string $titleUr, string $body, string $url, string $dedupe): void
    {
        if (! OnlineSettings::for($companyId, $branchId)['notify_staff']) {
            return;
        }

        Notifier::safely(function () use ($companyId, $branchId, $title, $titleUr, $body, $url, $dedupe): void {
            $users = $this->notifier->recipients('online.view', $companyId, $branchId)->all();
            if ($users !== []) {
                $this->notifier->toUsers($users, new ImsNotification(level: 'info', title: ['en' => $title, 'ur' => $titleUr], body: ['en' => $body, 'ur' => $body],
                    url: $url, companyId: $companyId, branchId: $branchId, dedupeKey: $dedupe));
            }
        });
    }

    /** @return array<string, string> */
    public static function placeVars(string $companyId, string $branchId): array
    {
        $c = DB::table('companies')->where('id', $companyId)->first(['name', 'short_name', 'phone']);
        $b = DB::table('branches')->where('id', $branchId)->first(['name', 'phone']);

        return ['institute' => (string) ($c->short_name ?: $c->name ?? ''), 'branch' => (string) ($b->name ?? ''), 'phone' => (string) ($b->phone ?: ($c->phone ?? ''))];
    }

    public static function when(\DateTimeInterface $at, string $companyId): array
    {
        $local = CarbonImmutable::instance($at)->setTimezone(MessagingSettings::timezone($companyId));

        return ['date' => $local->format('d-M-Y'), 'time' => $local->format('h:i A')];
    }
}
