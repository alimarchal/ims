<?php

namespace App\Services\Crm;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Who already has this phone / e-mail? Looks at students and guardians (their contact points), leads and marketing contacts of the
 * current company (every branch: a duplicate is a duplicate wherever it was typed). Raw queries always filter by company.
 */
final class DuplicateFinder
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    /**
     * @param  list<string>  $phones  normalized
     * @param  list<string>  $emails  normalized
     * @return list<array{type: string, id: string, name: string, match: string, status: ?string, branch: ?string}>
     */
    public function find(array $phones, array $emails, ?string $exceptLeadId = null, ?string $exceptContactId = null): array
    {
        $company = (string) $this->tenant->companyId();
        $phones = array_values(array_filter($phones));
        $emails = array_values(array_filter($emails));
        $out = [];

        if ($company === '' || ($phones === [] && $emails === [])) {
            return [];
        }

        $cp = DB::table('contact_points as cp')->where('cp.company_id', $company)->where('cp.is_active', true)
            ->where(fn ($q) => $q->whereIn('cp.value', array_merge($phones, $emails)))
            ->leftJoin('students as s', fn ($j) => $j->on('s.id', '=', 'cp.student_id')->whereNull('s.deleted_at'))
            ->leftJoin('student_guardians as sg', 'sg.guardian_id', '=', 'cp.guardian_id')
            ->leftJoin('students as s2', fn ($j) => $j->on('s2.id', '=', 'sg.student_id')->whereNull('s2.deleted_at'))
            ->select(['cp.value', 'cp.kind', DB::raw('COALESCE(s.id, s2.id) as student_id'), DB::raw("trim(COALESCE(s.first_name, s2.first_name) || ' ' || COALESCE(s.last_name, s2.last_name, '')) as student_name"),
                DB::raw('COALESCE(s.branch_id, s2.branch_id) as branch_id'), DB::raw('(cp.student_id IS NULL) as via_guardian')])
            ->limit(10)->get();

        $branches = DB::table('branches')->where('company_id', $company)->pluck('name', 'id');

        foreach ($cp as $row) {
            if ($row->student_id === null) {
                continue;
            }

            $out[] = ['type' => 'student', 'id' => (string) $row->student_id, 'name' => (string) $row->student_name, 'match' => $row->kind === 'email' ? 'email' : 'phone',
                'status' => $row->via_guardian ? 'guardian' : null, 'branch' => $branches[$row->branch_id] ?? null];
        }

        $leads = DB::table('leads')->where('company_id', $company)->whereNull('deleted_at')
            ->when($exceptLeadId, fn ($q) => $q->where('id', '!=', $exceptLeadId))
            ->where(fn ($q) => $q->whereIn('phone', $phones)->orWhereIn('phone2', $phones)->orWhereIn('email', $emails))
            ->orderByDesc('created_at')->limit(5)->get(['id', 'name', 'status', 'branch_id', 'phone', 'phone2', 'email']);

        foreach ($leads as $l) {
            $out[] = ['type' => 'lead', 'id' => (string) $l->id, 'name' => (string) $l->name, 'match' => in_array($l->phone, $phones, true) || in_array($l->phone2, $phones, true) ? 'phone' : 'email',
                'status' => (string) $l->status, 'branch' => $branches[$l->branch_id] ?? null];
        }

        $contacts = DB::table('marketing_contacts')->where('company_id', $company)->whereNull('deleted_at')
            ->when($exceptContactId, fn ($q) => $q->where('id', '!=', $exceptContactId))
            ->where(fn ($q) => $q->whereIn('phone', $phones)->orWhereIn('email', $emails))->limit(5)->get(['id', 'name', 'branch_id', 'phone', 'email']);

        foreach ($contacts as $c) {
            $out[] = ['type' => 'contact', 'id' => (string) $c->id, 'name' => (string) $c->name, 'match' => in_array($c->phone, $phones, true) ? 'phone' : 'email', 'status' => null, 'branch' => $branches[$c->branch_id] ?? null];
        }

        return $out;
    }

    /**
     * Bulk variant for imports: which of these values exist already, per source. Returns sets keyed by value.
     *
     * @param  list<string>  $phones
     * @param  list<string>  $emails
     * @return array{student: array<string, true>, contact: array<string, true>}
     */
    public function existing(array $phones, array $emails): array
    {
        $company = (string) $this->tenant->companyId();
        $values = array_values(array_unique(array_merge($phones, $emails)));
        $out = ['student' => [], 'contact' => []];

        if ($company === '' || $values === []) {
            return $out;
        }

        // students (and guardians of students): any contact point with this value
        foreach (DB::table('contact_points')->where('company_id', $company)->where('is_active', true)->whereIn('value', $values)->pluck('value') as $v) {
            $out['student'][(string) $v] = true;
        }

        foreach (DB::table('marketing_contacts')->where('company_id', $company)->whereNull('deleted_at')
            ->where(fn ($q) => $q->whereIn('phone', $phones)->orWhereIn('email', $emails))->get(['phone', 'email']) as $r) {
            $r->phone && $out['contact'][(string) $r->phone] = true;
            $r->email && $out['contact'][(string) $r->email] = true;
        }

        return $out;
    }

    /** @param  Collection<int, array<string, mixed>>|list<array<string, mixed>>  $matches */
    public static function summary(iterable $matches): string
    {
        return collect($matches)->map(fn ($m) => $m['type'].':'.$m['name'])->implode(', ');
    }
}
