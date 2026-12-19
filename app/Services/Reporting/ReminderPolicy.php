<?php

namespace App\Services\Reporting;

use App\Models\Messaging\ReminderRule;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Who gets an automatic reminder, on top of the rule itself (used by Messaging\ReminderScheduler and the reminder plan screen):
 *
 *  - programme rules: a rule with program_id applies only to that programme's invoices / classes, and a programme that has ANY
 *    rule of an event (switched on or off) no longer receives the general rules of that event (so "off" for one programme works);
 *  - student settings: muted (optionally until a date) = no automatic reminders; a channel list narrows the rule's channels.
 */
final class ReminderPolicy
{
    /** @return list<string> programme ids that have their own rules for the event */
    public static function programsWithOwnRules(string $companyId, string $event): array
    {
        return DB::table('reminder_rules')->where('company_id', $companyId)->where('event', $event)->whereNotNull('program_id')
            ->distinct()->pluck('program_id')->map(fn ($id) => (string) $id)->all();
    }

    /** Correlated NOT EXISTS for a student column (muted today). */
    public static function notMuted(Builder|\Illuminate\Database\Eloquent\Builder $q, string $studentColumn, CarbonImmutable $today): void
    {
        $q->whereNotExists(fn ($w) => $w->selectRaw('1')->from('student_reminder_settings as srs')->whereColumn('srs.student_id', $studentColumn)
            ->where('srs.muted', true)->where(fn ($u) => $u->whereNull('srs.muted_until')->orWhere('srs.muted_until', '>=', $today->toDateString())));
    }

    /**
     * Channel limits of students (only students that have a limit). @param list<string> $studentIds @return array<string, list<string>>
     */
    public static function channelLimits(array $studentIds): array
    {
        if ($studentIds === []) {
            return [];
        }

        return DB::table('student_reminder_settings')->whereIn('student_id', $studentIds)->whereNotNull('channels')->pluck('channels', 'student_id')
            ->map(fn ($c) => array_values(array_filter(explode(',', (string) $c))))->all();
    }

    /** @param list<string> $channels @param array<string, list<string>> $limits @return list<string> */
    public static function channelsFor(string $studentId, array $channels, array $limits): array
    {
        return isset($limits[$studentId]) ? array_values(array_intersect($channels, $limits[$studentId])) : $channels;
    }

    /** Scope an invoice / item query by the rule's programme (or away from programmes with their own rules). */
    public static function programScope(\Illuminate\Database\Eloquent\Builder $q, ReminderRule $rule, string $enrollmentRelation = 'enrollment'): void
    {
        $programId = $rule->getAttribute('program_id');
        if ($programId) {
            $q->whereHas($enrollmentRelation, fn ($e) => $e->where('program_id', $programId));

            return;
        }
        $own = self::programsWithOwnRules((string) $rule->company_id, $rule->event->value);
        if ($own !== []) {
            $q->where(fn ($w) => $w->whereDoesntHave($enrollmentRelation)->orWhereHas($enrollmentRelation, fn ($e) => $e->whereNotIn('program_id', $own)));
        }
    }
}
