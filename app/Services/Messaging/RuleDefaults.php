<?php

namespace App\Services\Messaging;

use App\Models\Messaging\ReminderRule;
use App\Models\Platform\Setting;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Seeds the default reminder rules once per company and resolves "which channels for this event" for event-driven messages. */
final class RuleDefaults
{
    /** @return list<array{event: string, offset: int, key: string, channels: list<string>, active: bool}> */
    public static function all(): array
    {
        return [
            ['event' => 'fee_due', 'offset' => -3, 'key' => 'fee_due_soon', 'channels' => ['whatsapp', 'email'], 'active' => true],
            ['event' => 'fee_due', 'offset' => 0, 'key' => 'fee_due_soon', 'channels' => ['whatsapp', 'email'], 'active' => true],
            ['event' => 'fee_overdue', 'offset' => 3, 'key' => 'fee_overdue', 'channels' => ['whatsapp', 'email'], 'active' => true],
            ['event' => 'fee_overdue', 'offset' => 7, 'key' => 'fee_overdue', 'channels' => ['whatsapp', 'email'], 'active' => true],
            ['event' => 'payment_received', 'offset' => 0, 'key' => 'payment_received', 'channels' => ['whatsapp', 'email'], 'active' => true],
            ['event' => 'class_start', 'offset' => -1, 'key' => 'class_start', 'channels' => ['whatsapp'], 'active' => true],
            ['event' => 'birthday', 'offset' => 0, 'key' => 'birthday', 'channels' => ['whatsapp'], 'active' => false],
        ];
    }

    /** Templates (always, idempotent) + rules (only the very first time, so a deleted rule never comes back). */
    public static function ensure(string $companyId): void
    {
        TemplateDefaults::ensure($companyId);

        if (Setting::allFor($companyId, null)['messaging.defaults_seeded'] ?? false) {
            return;
        }

        app(CurrentTenant::class)->runAs($companyId, null, function () use ($companyId): void {
            DB::transaction(function () use ($companyId): void {
                if (ReminderRule::query()->exists()) {
                    return;
                }

                $now = now();
                foreach (self::all() as $d) {
                    $id = (string) Str::uuid7();
                    DB::table('reminder_rules')->insert(['id' => $id, 'company_id' => $companyId, 'branch_id' => null, 'event' => $d['event'], 'offset_days' => $d['offset'],
                        'template_key' => $d['key'], 'send_time' => '10:00', 'is_active' => $d['active'], 'created_at' => $now, 'updated_at' => $now]);
                    foreach ($d['channels'] as $ch) {
                        DB::table('reminder_rule_channels')->insert(['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'reminder_rule_id' => $id, 'channel' => $ch, 'created_at' => $now, 'updated_at' => $now]);
                    }
                }
            });
        });

        Setting::put('messaging.defaults_seeded', true, 'messaging', null, $companyId);
    }

    /**
     * Channels configured for an event-driven message (payment received ...): the active rule's channels (branch rule wins),
     * `[]` when every rule of the event is switched off (nothing is sent), or null when no rule exists (use company defaults).
     *
     * @return list<string>|null
     */
    public static function channelsFor(string $companyId, string $event, ?string $branchId): ?array
    {
        self::ensure($companyId);

        return app(CurrentTenant::class)->runAs($companyId, null, function () use ($event, $branchId): ?array {
            $rules = ReminderRule::query()->where('event', $event)->with('channels')
                ->orderByRaw('branch_id IS NULL')->get()
                ->filter(fn (ReminderRule $r) => $r->branch_id === null || $r->branch_id === $branchId);

            if ($rules->isEmpty()) {
                return null;
            }

            $active = $rules->where('is_active', true);

            return $active->isEmpty() ? [] : $active->first()->channels->map(fn ($c) => $c->channel->value)->values()->all();
        });
    }
}
