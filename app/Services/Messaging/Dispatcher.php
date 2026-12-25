<?php

namespace App\Services\Messaging;

use App\Models\Messaging\MessageOutbox;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Sends queued rows that are due: oldest first, one row per transaction (FOR UPDATE SKIP LOCKED, so two workers never send twice).
 * Retries with backoff, fails permanently after max attempts, defers automated messages out of quiet hours and over the daily cap.
 * wa.me link-mode rows are never sent here: staff open them (and mark them sent) in the outbox.
 */
final class Dispatcher
{
    /** @var array<string, int> companyId => sent today (memo per run) */
    private array $sentToday = [];

    public function __construct(private readonly ProviderRegistry $providers, private readonly CurrentTenant $tenant) {}

    /** @return array{sent: int, failed: int, retried: int, deferred: int} */
    public function run(?int $limit = null, ?string $companyId = null): array
    {
        $limit ??= (int) config('messaging.dispatch.batch', 100);
        $out = ['sent' => 0, 'failed' => 0, 'retried' => 0, 'deferred' => 0];
        $this->sentToday = [];
        $seen = [];

        for ($i = 0; $i < $limit; $i++) {
            $state = $this->tenant->withoutTenancy(fn () => DB::transaction(fn () => $this->one($companyId, $seen)));

            if ($state === null) {
                break;
            }

            $out[$state]++;
        }

        return $out;
    }

    /** Dispatch a single row now (UI "send now"). Returns the new status. */
    public function sendNow(MessageOutbox $row): string
    {
        return (string) $this->tenant->withoutTenancy(fn () => DB::transaction(function () use ($row) {
            $locked = MessageOutbox::withoutGlobalScopes()->whereKey($row->getKey())->where('status', 'queued')->lockForUpdate()->first();

            if ($locked === null) {
                return 'noop';
            }

            return $this->process($locked, true) ?? 'sent';
        }));
    }

    /** @param  list<string>  $seen ids already looked at in this run */
    private function one(?string $companyId, array &$seen): ?string
    {
        $q = MessageOutbox::withoutGlobalScopes()->where('status', 'queued')->where('scheduled_at', '<=', now())
            ->when($companyId, fn ($q) => $q->where('company_id', $companyId))
            ->when($seen, fn ($q) => $q->whereNotIn('id', $seen))
            ->orderBy('scheduled_at')->limit(1)->lock('for update skip locked');

        if ($this->providers->whatsapp()->mode() === 'link') {
            $q->where('channel', '!=', 'whatsapp');
        }

        $row = $q->first();

        if ($row === null) {
            return null;
        }

        $seen[] = $row->id;

        return $this->process($row, false) ?? 'deferred';
    }

    /** @return 'sent'|'failed'|'retried'|'deferred'|null */
    private function process(MessageOutbox $row, bool $manual): ?string
    {
        $company = (string) $row->company_id;
        $automated = (bool) ($row->payload['automated'] ?? false);

        if ($automated && ! $manual) {
            $now = CarbonImmutable::now();

            if (MessagingSettings::inQuietHours($now, $company)) {
                $this->defer($row, $this->quietEnd($now, $company), 'quiet hours');

                return 'deferred';
            }

            $cap = MessagingSettings::dailyCap($company);

            if ($cap > 0 && $this->sentTodayCount($company) >= $cap) {
                $this->defer($row, CarbonImmutable::now(MessagingSettings::timezone($company))->addDay()->startOfDay()->addMinutes(5), 'daily cap');

                return 'deferred';
            }
        }

        $channel = $row->channel->value;
        $driver = $this->providers->driver($channel);

        if ($driver === null) {
            $this->finish($row, 'failed', null, 'No driver for channel.');

            return 'failed';
        }

        $row->attempts = (int) $row->attempts + 1;
        $row->last_attempt_at = now();

        try {
            $result = $driver->send($row);
        } catch (\Throwable $e) {
            Log::warning('messaging: driver crashed', ['outbox' => $row->id, 'type' => class_basename($e)]);
            $result = SendResult::retry('Driver error: '.class_basename($e));
        }

        if ($result->state === 'sent') {
            $this->finish($row, 'sent', $result->providerId, null);
            $this->sentToday[$company] = $this->sentTodayCount($company) + 1;

            return 'sent';
        }

        if ($result->state === 'manual') {
            $row->save();

            return 'deferred';
        }

        $max = (int) config('messaging.dispatch.max_attempts', 5);

        if ($result->state === 'failed' || $row->attempts >= $max) {
            $this->finish($row, 'failed', null, (string) $result->error);

            return 'failed';
        }

        $steps = (array) config('messaging.dispatch.backoff_minutes', [2, 10, 60]);
        $wait = (int) ($steps[min($row->attempts - 1, count($steps) - 1)] ?? 10);
        $row->forceFill(['error' => $result->error, 'scheduled_at' => now()->addMinutes($wait)])->save();

        return 'retried';
    }

    private function finish(MessageOutbox $row, string $status, ?string $providerId, ?string $error): void
    {
        $row->forceFill(['status' => $status, 'provider_message_id' => $providerId, 'error' => $error, 'sent_at' => $status === 'sent' ? now() : null])->save();
    }

    private function defer(MessageOutbox $row, \DateTimeInterface $until, string $why): void
    {
        $row->forceFill(['scheduled_at' => $until, 'error' => 'deferred: '.$why])->save();
    }

    private function quietEnd(CarbonImmutable $now, string $company): CarbonImmutable
    {
        $tz = MessagingSettings::timezone($company);
        $end = MessagingSettings::quietHours($company)['end'];
        $local = $now->setTimezone($tz);
        $candidate = $local->setTimeFromTimeString($end);

        return ($candidate->lte($local) ? $candidate->addDay() : $candidate)->setTimezone(config('app.timezone'));
    }

    private function sentTodayCount(string $company): int
    {
        return $this->sentToday[$company] ??= MessageOutbox::withoutGlobalScopes()->where('company_id', $company)->where('status', 'sent')
            ->where('sent_at', '>=', CarbonImmutable::now(MessagingSettings::timezone($company))->startOfDay()->setTimezone(config('app.timezone')))->count();
    }
}
