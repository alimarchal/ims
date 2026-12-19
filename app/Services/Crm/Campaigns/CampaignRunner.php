<?php

namespace App\Services\Crm\Campaigns;

use App\Models\Crm\Campaign;
use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Models\Student\Student;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Crm\CrmMessenger;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns a campaign into outbox rows through the Messenger (consent, quiet hours and the daily cap are applied there / in CrmMessenger),
 * and records one campaign_recipients row per (person, channel) so the report can show queued / sent / failed / skipped.
 */
final class CampaignRunner
{
    public const FOOTER = ['en' => 'Reply STOP to unsubscribe.', 'ur' => 'بند کرنے کے لیے STOP لکھیں۔'];

    public function __construct(private readonly AudienceBuilder $audience, private readonly CrmMessenger $messenger, private readonly CurrentTenant $tenant, private readonly Notifier $notifier) {}

    /** Idempotent: a person + channel is processed once even if the job restarts. */
    public function run(Campaign $campaign): void
    {
        $campaign->forceFill(['status' => 'running', 'started_at' => $campaign->started_at ?? now()])->save();
        $aud = AudienceBuilder::normalize((array) $campaign->audience);
        $channels = array_values((array) $campaign->channels);
        $accessible = $this->branchIds($campaign);
        $body = rtrim((string) $campaign->body)."\n\n".self::FOOTER[$campaign->locale];
        $queued = 0;

        foreach (AudienceBuilder::SOURCES as $source) {
            if (! $aud[$source]['enabled']) {
                continue;
            }

            $type = rtrim($source, 's');
            $idColumn = ['students' => 'students.id', 'leads' => 'leads.id', 'contacts' => 'marketing_contacts.id'][$source];
            $this->audience->query($source, $aud, $accessible)
                ->chunkById(100, function ($people) use ($campaign, $channels, $body, $type, &$queued): void {
                    foreach ($people as $person) {
                        $queued += $this->one($campaign, $type, $person, $channels, $body);
                    }
                }, $idColumn, 'id');
        }

        $campaign->forceFill(['status' => 'done', 'finished_at' => now()])->save();
        $this->notifyOwner($campaign, $queued);
    }

    /** @param  list<string>  $channels @return int queued messages */
    private function one(Campaign $c, string $type, Model $person, array $channels, string $body): int
    {
        $already = DB::table('campaign_recipients')->where('campaign_id', $c->id)->where('source_type', $type)->where('source_id', $person->getKey())->pluck('channel')->all();
        $todo = array_values(array_diff($channels, $already));

        if ($todo === []) {
            return 0;
        }

        $queued = 0;

        // address-level de-duplication between sources (same mobile as a lead AND a contact): only the first one is messaged
        if (! $person instanceof Student) {
            foreach ($todo as $ch) {
                [$addr] = $this->messenger->address($person, $ch);

                if ($addr !== null && DB::table('campaign_recipients')->where('campaign_id', $c->id)->where('channel', $ch)->where('address', $addr)->exists()) {
                    $this->record($c, $type, $person, $ch, '-', 'skipped', 'duplicate', null);
                    $todo = array_values(array_diff($todo, [$ch]));
                }
            }
        }

        if ($todo === []) {
            return 0;
        }

        foreach ($this->messenger->send($person, $todo, $body, $c->subject ?: $c->name, $c->locale, [], 'camp:'.$c->id.':'.$type.':'.$person->getKey(), $c->created_by, null, true, $c->template_key) as $r) {
            $this->record($c, $type, $person, $r['channel'], $r['address'], $r['status'], $r['reason'], $r['outbox']?->id);
            $queued += $r['status'] === 'queued' ? 1 : 0;
        }

        return $queued;
    }

    private function record(Campaign $c, string $type, Model $person, string $channel, string $address, string $status, ?string $reason, ?string $outboxId): void
    {
        DB::table('campaign_recipients')->insertOrIgnore(['id' => (string) Str::uuid7(), 'company_id' => $c->company_id, 'campaign_id' => $c->id, 'source_type' => $type, 'source_id' => $person->getKey(),
            'channel' => $channel, 'address' => $address, 'status' => $status, 'skip_reason' => $status === 'skipped' ? ($reason ?: 'skipped') : null, 'outbox_id' => $outboxId, 'created_at' => now()]);
    }

    /** @return list<string> branches the audience may use (the campaign's own branch, or every branch of the company for an institute-wide campaign) */
    private function branchIds(Campaign $c): array
    {
        return $c->branch_id !== null ? [(string) $c->branch_id] : DB::table('branches')->where('company_id', $c->company_id)->pluck('id')->map(fn ($i) => (string) $i)->all();
    }

    private function notifyOwner(Campaign $c, int $queued): void
    {
        Notifier::safely(function () use ($c, $queued): void {
            $user = $c->created_by ? User::query()->forCompany((string) $c->company_id)->find($c->created_by) : null;

            if ($user !== null) {
                $this->notifier->toUsers([$user], new ImsNotification(
                    level: $queued > 0 ? 'success' : 'warning', title: ['en' => 'Campaign sent to the outbox', 'ur' => 'مہم آؤٹ باکس میں بھیج دی گئی'],
                    body: ['en' => $c->name.': '.$queued.' messages queued', 'ur' => $c->name.': '.$queued.' پیغامات قطار میں'], url: '/crm/campaigns/'.$c->id, companyId: (string) $c->company_id,
                    branchId: $c->branch_id ? (string) $c->branch_id : null, dedupeKey: 'campaign-done:'.$c->id));
            }
        });
    }

    /** @return array{queued: int, sent: int, failed: int, skipped: int, by_channel: array<string, array<string, int>>, skip_reasons: array<string, int>} */
    public static function report(Campaign $c): array
    {
        $rows = DB::table('campaign_recipients as r')->leftJoin('message_outbox as o', 'o.id', '=', 'r.outbox_id')
            ->where('r.company_id', $c->company_id)->where('r.campaign_id', $c->id)
            ->selectRaw('COALESCE(o.status, r.status) as st, r.channel, count(*) as n')->groupBy('st', 'r.channel')->get();
        $out = ['queued' => 0, 'sent' => 0, 'failed' => 0, 'skipped' => 0, 'by_channel' => [], 'skip_reasons' => []];

        foreach ($rows as $r) {
            $st = (string) $r->st;
            $out[$st] = ($out[$st] ?? 0) + (int) $r->n;
            $out['by_channel'][$r->channel][$st] = (int) $r->n;
        }

        $out['skip_reasons'] = DB::table('campaign_recipients')->where('company_id', $c->company_id)->where('campaign_id', $c->id)->where('status', 'skipped')
            ->selectRaw('skip_reason, count(*) as n')->groupBy('skip_reason')->pluck('n', 'skip_reason')->map(fn ($n) => (int) $n)->all();

        return $out;
    }
}
