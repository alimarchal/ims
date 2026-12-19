<?php

namespace App\Services\Crm\Campaigns;

use App\Models\Crm\Lead;
use App\Models\Crm\MarketingContact;
use App\Services\Messaging\AudienceQuery;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/**
 * Builds the people of a campaign from three sources (students, inquiries, imported contacts) and counts who can really be reached.
 * Branch and company scopes of the models always apply; the `branch_id` filters only narrow further and must be one of $accessible.
 *
 * Audience shape: {students: {enabled, branch_id?, program_id?, statuses[], fee}, leads: {enabled, statuses[], program_id?, branch_id?}, contacts: {enabled, tags[], source?, branch_id?}}
 */
final class AudienceBuilder
{
    public const SOURCES = ['students', 'leads', 'contacts'];

    /** @param  array<string, mixed>  $aud */
    public static function normalize(array $aud): array
    {
        $s = (array) ($aud['students'] ?? []);
        $l = (array) ($aud['leads'] ?? []);
        $c = (array) ($aud['contacts'] ?? []);

        return [
            'students' => ['enabled' => (bool) ($s['enabled'] ?? false), 'branch_id' => $s['branch_id'] ?? null, 'program_id' => $s['program_id'] ?? null, 'statuses' => array_values((array) ($s['statuses'] ?? ['active'])), 'fee' => $s['fee'] ?? 'any'],
            'leads' => ['enabled' => (bool) ($l['enabled'] ?? false), 'branch_id' => $l['branch_id'] ?? null, 'program_id' => $l['program_id'] ?? null, 'statuses' => array_values((array) ($l['statuses'] ?? Lead::OPEN))],
            'contacts' => ['enabled' => (bool) ($c['enabled'] ?? false), 'branch_id' => $c['branch_id'] ?? null, 'tags' => array_values(array_filter((array) ($c['tags'] ?? []))), 'source' => $c['source'] ?? null],
        ];
    }

    /** @param  array<string, mixed>  $aud  normalized @param  list<string>  $accessible */
    public function students(array $aud, array $accessible): Builder
    {
        $s = $aud['students'];

        return AudienceQuery::students(['branch_id' => $s['branch_id'], 'program_id' => $s['program_id'], 'statuses' => $s['statuses'], 'fee' => $s['fee'] ?? 'any'], $accessible);
    }

    /** @param  array<string, mixed>  $aud  @param  list<string>  $accessible */
    public function leads(array $aud, array $accessible): Builder
    {
        $l = $aud['leads'];
        $q = Lead::query()->whereIn('status', array_values(array_intersect($l['statuses'], Lead::STATUSES)) ?: Lead::OPEN);

        if (! empty($l['branch_id']) && in_array($l['branch_id'], $accessible, true)) {
            $q->where('leads.branch_id', $l['branch_id']);
        }

        if (! empty($l['program_id'])) {
            $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('lead_programs as lp')->whereColumn('lp.lead_id', 'leads.id')->where('lp.program_id', $l['program_id'])->where('lp.company_id', app(CurrentTenant::class)->companyId()));
        }

        return $q;
    }

    /** @param  array<string, mixed>  $aud  @param  list<string>  $accessible */
    public function contacts(array $aud, array $accessible): Builder
    {
        $c = $aud['contacts'];
        $q = MarketingContact::query();

        if (! empty($c['branch_id']) && in_array($c['branch_id'], $accessible, true)) {
            $q->where('marketing_contacts.branch_id', $c['branch_id']);
        }

        if (! empty($c['source']) && in_array($c['source'], MarketingContact::SOURCES, true)) {
            $q->where('marketing_contacts.source', $c['source']);
        }

        if ($c['tags'] !== []) {
            $tags = array_map(fn ($t) => mb_strtolower(trim((string) $t)), $c['tags']);
            $q->whereExists(fn ($w) => $w->select(DB::raw(1))->from('marketing_contact_tags as t')->whereColumn('t.contact_id', 'marketing_contacts.id')->whereIn('t.tag', $tags)->where('t.company_id', app(CurrentTenant::class)->companyId()));
        }

        return $q;
    }

    /**
     * Restrict a people query to those reachable on at least one of the channels (consent + address), as the runner would.
     *
     * @param  list<string>  $channels
     */
    public function reachable(string $source, Builder $q, array $channels): Builder
    {
        return (clone $q)->where(function (Builder $w) use ($source, $channels): void {
            foreach ($channels as $channel) {
                $w->orWhere(fn (Builder $one) => $this->channelFilter($source, $one, $channel));
            }
        });
    }

    /**
     * @param  array<string, mixed>  $aud  normalized
     * @param  list<string>  $channels
     * @param  list<string>  $accessible
     * @return array{sources: array<string, array{total: int, reachable: int, excluded: int, by_channel: array<string, int>}>, total: int, reachable: int, excluded: int}
     */
    public function preview(array $aud, array $channels, array $accessible): array
    {
        $channels = array_values(array_intersect($channels, ['sms', 'whatsapp', 'email']));
        $out = ['sources' => [], 'total' => 0, 'reachable' => 0, 'excluded' => 0];

        foreach (self::SOURCES as $source) {
            if (! $aud[$source]['enabled']) {
                continue;
            }

            $q = $this->query($source, $aud, $accessible);
            $total = (clone $q)->count();
            $by = [];

            foreach ($channels as $ch) {
                $by[$ch] = $this->channelCount($source, $q, $ch);
            }

            $reach = $channels === [] ? 0 : $this->reachable($source, $q, $channels)->count();
            $out['sources'][$source] = ['total' => $total, 'reachable' => $reach, 'excluded' => $total - $reach, 'by_channel' => $by];
            $out['total'] += $total;
            $out['reachable'] += $reach;
            $out['excluded'] += $total - $reach;
        }

        return $out;
    }

    /** @param  array<string, mixed>  $aud  @param  list<string>  $accessible */
    public function query(string $source, array $aud, array $accessible): Builder
    {
        return match ($source) {
            'students' => $this->students($aud, $accessible),
            'leads' => $this->leads($aud, $accessible),
            'contacts' => $this->contacts($aud, $accessible),
        };
    }

    private function channelCount(string $source, Builder $q, string $channel): int
    {
        return $this->channelFilter($source, clone $q, $channel)->count();
    }

    private function channelFilter(string $source, Builder $q, string $channel): Builder
    {
        $kind = $channel === 'email' ? 'email' : 'mobile';

        if ($source === 'students') {
            $flag = 'cp.'.$channel.'_opt_in';
            $cp = fn ($w) => $w->select(DB::raw(1))->from('contact_points as cp')->where('cp.is_active', true)->where('cp.kind', $kind)->where($flag, true);

            return $q->where(fn ($x) => $x
                ->whereExists(fn ($w) => $cp($w)->whereColumn('cp.student_id', 'students.id'))
                ->orWhereExists(fn ($w) => $cp($w)->join('student_guardians as sg', 'sg.guardian_id', '=', 'cp.guardian_id')->whereColumn('sg.student_id', 'students.id')));
        }

        $table = $source === 'leads' ? 'leads' : 'marketing_contacts';
        $flag = $source === 'leads' ? 'consent_'.$channel : $channel.'_consent';

        return $q->whereNull($table.'.opted_out_at')->where($table.'.'.$flag, true)->whereNotNull($table.'.'.($channel === 'email' ? 'email' : 'phone'));
    }
}
