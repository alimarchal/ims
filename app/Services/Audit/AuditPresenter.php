<?php

namespace App\Services\Audit;

use App\Models\User;
use App\Support\Database\Sql;
use Illuminate\Support\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Turns activity_log rows into what a person reads: a sentence in English and Urdu, the record with a link (only where the reader may
 * open it), and the changed fields as before / after. Names of records are read in one query per type; secrets never leave this class.
 */
class AuditPresenter
{
    private const SECRET = '/pass(word|code|wd)|token|secret|two_factor|recovery|api_?key|otp|remember|hash|signature|credential|private_?key/i';

    /** Not worth a line in the details: technical ids and numbers. */
    private const HIDDEN = ['id', 'uuid', 'company_id', 'created_by', 'updated_by', 'created_at', 'updated_at', 'group', 'ip', 'user_agent'];

    /** Record type => [table, name expression (alias r), URL with {id}, permission(s) to open it] */
    private const SUBJECTS = [
        'Student' => ['students', "trim(concat_ws(' ', r.first_name, r.last_name)) || ' (' || r.admission_no || ')'", '/students/{id}', ['students.view']],
        'Enrollment' => ['enrollments', "(SELECT trim(concat_ws(' ', s.first_name, s.last_name)) FROM students s WHERE s.id = r.student_id)", '/enrollments/{id}', ['enrollments.view', 'schedule.view']],
        'Invoice' => ['invoices', 'r.number', '/invoices/{id}', ['invoices.view']],
        'Payment' => ['payments', 'r.number', '/payments/{id}', ['payments.view']],
        'Refund' => ['refunds', 'r.number', null, []],
        'User' => ['users', 'r.name', '/admin/users/{uuid}', ['users.view']],
        'Role' => ['roles', 'r.name', '/admin/roles/{name}', ['roles.view']],
        'Branch' => ['branches', 'r.name', '/admin/branches/{id}/edit', ['branches.update']],
        'Company' => ['companies', 'r.name', '/admin/company', ['company.manage']],
        'Course' => ['courses', 'r.name', '/academics/courses', ['catalog.view']],
        'Program' => ['programs', 'r.name', '/academics/programs/{id}', ['catalog.view']],
        'PacePlan' => ['pace_plans', 'r.name', null, []],
        'Room' => ['rooms', 'r.name', null, []],
        'TimeSlot' => ['time_slots', 'r.label', null, []],
        'Holiday' => ['holidays', 'r.name', null, []],
        'FeeType' => ['fee_types', 'r.name', null, []],
        'FeeRate' => ['fee_rates', '(SELECT t.name FROM fee_types t WHERE t.id = r.fee_type_id)', null, []],
        'FeeRevision' => ['fee_revisions', 'r.title', '/fees/revisions/{id}', ['fees.view']],
        'DiscountScheme' => ['discount_schemes', 'r.name', null, []],
        'Offer' => ['offers', 'r.name', '/promotions/offers/{id}', ['promotions.view']],
        'Coupon' => ['coupons', 'r.code', null, []],
        'CertificateIssue' => ['certificate_issues', 'r.serial', null, []],
        'Lead' => ['leads', 'r.name', '/crm/leads/{id}', ['crm.view']],
        'OnlineRegistration' => ['online_registrations', "r.name || ' (' || r.reference || ')'", '/online/{id}', ['online.view']],
        'OnlineLink' => ['online_links', 'r.name', null, []],
        'PayrollRun' => ['payroll_runs', 'r.number', '/payroll/runs/{id}', ['payroll.view']],
        'PayrollProfile' => ['payroll_profiles', 'r.name', '/payroll/staff/{id}', ['payroll.view']],
        'District' => ['districts', 'r.name', '/admin/lists?list=districts', ['settings.manage']],
        'Qualification' => ['qualifications', 'r.name', '/admin/lists?list=qualifications', ['settings.manage']],
        'PhoneNetwork' => ['phone_networks', 'r.name', '/admin/lists?list=phone_networks', ['settings.manage']],
        'StudentStatus' => ['student_statuses', 'r.label_en', '/admin/lists?list=student_statuses', ['settings.manage']],
        'Lookup' => ['lookups', 'r.label_en', '/admin/lists', ['settings.manage']],
        'BloodGroup' => ['blood_groups', 'r.code', '/admin/lists?list=blood_groups', ['settings.manage']],
    ];

    /** `<key>_id` / `<key>_ids` in the properties => record type whose name replaces the id. */
    private const IDS = [
        'branch' => 'Branch', 'status' => 'StudentStatus', 'program' => 'Program', 'course' => 'Course', 'fee_type' => 'FeeType', 'pace_plan' => 'PacePlan', 'room' => 'Room',
        'student' => 'Student', 'enrollment' => 'Enrollment', 'invoice' => 'Invoice', 'payment' => 'Payment', 'district' => 'District', 'qualification' => 'Qualification',
        'blood_group' => 'BloodGroup', 'referral_source' => 'Lookup', 'admission_type' => 'Lookup', 'computer_knowledge' => 'Lookup', 'concession_reason' => 'Lookup',
        'discount_scheme' => 'DiscountScheme', 'slot' => 'TimeSlot', 'time_slot' => 'TimeSlot', 'teacher' => 'User', 'user' => 'User', 'from_branch' => 'Branch', 'to_branch' => 'Branch',
    ];

    /** @var array<string, array<string, object>> type => id => {id, name, uuid?} */
    private array $names = [];

    /**
     * @param  Collection<int, object>  $rows  rows of AuditTrail::select()
     * @return list<array<string, mixed>>
     */
    public function rows(Collection $rows, User $reader, string $timezone, bool $details = true): array
    {
        $props = $rows->mapWithKeys(fn ($r) => [$r->id => (array) (json_decode((string) $r->properties, true) ?? [])]);
        $this->load($rows, $details ? $props : collect());

        return $rows->map(function ($r) use ($props, $reader, $timezone, $details) {
            $event = (string) ($r->event ?? $r->description);
            $type = $r->subject_type ? class_basename($r->subject_type) : null;
            $data = $props[$r->id];
            $found = $type ? ($this->names[$type][(string) $r->subject_id] ?? null) : null;
            $name = $this->name($event, $found?->name, $data);
            [$action, , , $sensitive] = AuditVocabulary::verb($event);
            $at = Carbon::parse((string) $r->created_at)->setTimezone($timezone); // the value carries its offset
            $area = AuditVocabulary::area($event);
            $sentence = AuditVocabulary::sentence($event, $r->causer_name, is_array($name) ? $name['en'] : $name);

            return [
                'id' => (int) $r->id,
                'event' => $event,
                'sentence' => is_array($name) ? ['en' => $sentence['en'], 'ur' => AuditVocabulary::sentence($event, $r->causer_name, $name['ur'])['ur']] : $sentence,
                'action' => ['key' => $action, 'tone' => AuditVocabulary::ACTIONS[$action][0], 'en' => AuditVocabulary::ACTIONS[$action][1], 'ur' => AuditVocabulary::ACTIONS[$action][2]],
                'area' => ['en' => AuditVocabulary::AREAS[$area][0], 'ur' => AuditVocabulary::AREAS[$area][1]],
                'sensitive' => $sensitive,
                'record' => $type === null ? null : AuditVocabulary::type($r->subject_type) + ['name' => $found?->name, 'href' => $found ? $this->href($type, $found, $reader) : null],
                'who' => $r->causer_name,
                'branch' => $r->branch_name,
                'ip' => $r->ip_address,
                'day' => $at->format('Y-m-d'),
                'time' => $at->format('H:i'),
                'note' => $r->description !== '' && $r->description !== $event ? $r->description : null,
            ] + ($details ? ['changes' => $this->changes($data), 'facts' => $this->facts($data)] : []);
        })->values()->all();
    }

    /** Before / after of the changed fields. @return list<array<string, mixed>> */
    private function changes(array $data): array
    {
        $old = $data['old'] ?? $data['before'] ?? null;
        $new = $data['new'] ?? $data['after'] ?? null;
        if (! is_array($old) && ! is_array($new)) {
            return $old === null && $new === null ? [] : [$this->change('value', $old, $new)];
        }

        $old = (array) $old;
        $new = (array) $new;
        $rows = [];
        foreach (array_unique([...array_keys($old), ...array_keys($new)]) as $key) {
            $key = (string) $key;
            if (! in_array($key, self::HIDDEN, true) && ($old[$key] ?? null) != ($new[$key] ?? null)) {
                $rows[] = $this->change($key, $old[$key] ?? null, $new[$key] ?? null) + ['known' => array_key_exists($key, $new)];
            }
        }

        return array_slice($rows, 0, 60);
    }

    private function change(string $key, mixed $old, mixed $new): array
    {
        return ['field' => AuditVocabulary::field($key), 'old' => $this->text($key, $old), 'new' => $this->text($key, $new)];
    }

    /** Everything else that was recorded with the entry (reason, number, amount ...). @return list<array<string, mixed>> */
    private function facts(array $data): array
    {
        $facts = [];
        foreach (array_diff_key($data, array_flip(['old', 'new', 'before', 'after', 'fields', ...self::HIDDEN])) as $key => $value) {
            $key = (string) $key;
            // {"values": {...}}: one line per value
            foreach ($key === 'values' && is_array($value) ? $value : [$key => $value] as $k => $v) {
                $text = $this->text((string) $k, $v);
                if ($text !== null) {
                    $facts[] = ['field' => AuditVocabulary::field((string) $k), 'value' => $text];
                }
            }
        }

        return array_slice($facts, 0, 40);
    }

    /** One readable value; NULL = nothing recorded. "true"/"false" are translated in the browser. */
    private function text(string $key, mixed $value): ?string
    {
        if ($value === null || $value === '' || $value === []) {
            return null;
        }
        if (preg_match(self::SECRET, $key)) {
            return '***';
        }
        if (is_bool($value)) {
            return $value ? 'true' : 'false';
        }
        if (is_array($value)) {
            $parts = [];
            foreach ($value as $k => $v) {
                $text = $this->text(is_int($k) ? $key : (string) $k, $v);
                if ($text !== null) {
                    $parts[] = is_int($k) ? $text : AuditVocabulary::field((string) $k)['en'].': '.$text;
                }
            }

            return $parts === [] ? null : Str::limit(implode(', ', $parts), 600);
        }

        $value = (string) $value;
        if (Str::isUuid($value)) {
            $type = self::IDS[(string) preg_replace('/_ids?$/', '', $key)] ?? null;

            return ($type ? $this->names[$type][$value]->name ?? null : null) ?? Str::substr($value, 0, 8).'…';
        }

        return Str::limit($value, 600);
    }

    /** @return string|array{en: string, ur: string}|null */
    private function name(string $event, ?string $found, array $data): string|array|null
    {
        if (str_starts_with($event, 'form_list.')) {
            $list = AuditVocabulary::LISTS[(string) ($data['list'] ?? '')] ?? null;
            $value = is_scalar($data['name'] ?? null) ? ' ('.$data['name'].')' : '';

            return $list ? ['en' => $list[0].$value, 'ur' => $list[1].$value] : $found;
        }
        if ($found !== null) {
            return $found;
        }

        // a deleted record, or an entry without one: the name it had is usually in the properties
        foreach (['name', 'number', 'code', 'serial', 'title', 'reference', 'role', 'label'] as $key) {
            foreach ([$data, (array) ($data['new'] ?? []), (array) ($data['old'] ?? [])] as $source) {
                if (is_string($source[$key] ?? null) && $source[$key] !== '') {
                    return Str::limit($source[$key], 80);
                }
            }
        }

        return null;
    }

    private function href(string $type, object $record, User $reader): ?string
    {
        [, , $url, $permissions] = self::SUBJECTS[$type];

        if ($url === null || ! $reader->canAny($permissions)) {
            return null;
        }

        return str_replace(['{id}', '{uuid}', '{name}'], [(string) $record->id, (string) ($record->uuid ?? ''), rawurlencode((string) $record->name)], $url);
    }

    /** Names of all records mentioned on the page: one query per type. */
    private function load(Collection $rows, Collection $props): void
    {
        $wanted = [];
        foreach ($rows as $r) {
            if ($r->subject_type && $r->subject_id !== null) {
                $wanted[class_basename($r->subject_type)][(string) $r->subject_id] = true;
            }
        }
        foreach ($props as $data) {
            $this->collect($data, $wanted);
        }

        foreach (array_intersect_key($wanted, self::SUBJECTS) as $type => $ids) {
            [$table, $expr] = self::SUBJECTS[$type];
            $uuid = $table !== 'users' && $table !== 'roles';
            $ids = array_filter(array_map('strval', array_keys($ids)), fn (string $id) => $uuid ? Str::isUuid($id) : ctype_digit($id));
            $people = $table === 'users' ? array_filter(array_map('strval', array_keys($wanted[$type])), fn (string $id) => Str::isUuid($id)) : [];
            if ($ids === [] && $people === []) {
                continue;
            }

            // roles are shared between institutes (no company_id) and a company is its own row
            $query = DB::table($table.' as r')->when(! in_array($table, ['roles', 'companies'], true), fn ($q) => $q->forCompany());
            $found = $query->where(fn ($w) => $w->whereIn('r.id', $ids)->when($people !== [], fn ($p) => $p->orWhereIn('r.uuid', $people)))
                ->selectRaw(Sql::text('r.id').' AS id, '.($table === 'users' ? Sql::text('r.uuid').' AS uuid, ' : '')."{$expr} AS name")->get();

            foreach ($found as $record) {
                $this->names[$type][$record->id] = $record;
                if (isset($record->uuid)) {
                    $this->names[$type][$record->uuid] = $record;
                }
            }
        }
    }

    private function collect(array $data, array &$wanted, string $parent = ''): void
    {
        foreach ($data as $key => $value) {
            $key = is_int($key) ? $parent : (string) $key;
            if (is_array($value)) {
                $this->collect($value, $wanted, $key);
            } elseif (is_string($value) && Str::isUuid($value) && ($type = self::IDS[(string) preg_replace('/_ids?$/', '', $key)] ?? null)) {
                $wanted[$type][$value] = true;
            }
        }
    }
}
