<?php

namespace App\Services\Catalog\Import;

use App\Enums\CourseCategory;
use App\Enums\ProgramKind;
use App\Enums\RoomKind;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\FeeRateService;
use App\Services\Catalog\RateKey;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Throwable;

/**
 * Validates a parsed catalogue file (preview) and applies it (commit). Create or update by code, NEVER delete. Only the columns
 * present in the file are touched, so a partial file cannot blank other columns. Fee rows are effective-dated: a new
 * (key, effective_from) goes through FeeRateService::add (closes the rate it interrupts), the same start date with another amount
 * is a correction that is refused when the rate was already used on an invoice.
 */
final class CatalogImporter
{
    public function __construct(private readonly AuditLogger $audit, private readonly FeeRateService $rates, private readonly CurrentTenant $tenant) {}

    /**
     * @param  array{sheets: array<string, list<array<string, mixed>>>, headers: array<string, list<string>>}  $parsed
     * @return array{sheets: array<string, array{rows: list<array<string, mixed>>, counts: array<string, int>}>, totals: array<string, int>}
     */
    public function analyse(array $parsed, User $user): array
    {
        $ctx = new class
        {
            public array $courses = [];

            public array $programs = [];

            public array $feeTypes = [];

            public array $paces = [];

            public array $branches = [];

            public array $newCourses = [];

            public array $newPrograms = [];

            public array $accessible = [];

            public bool $allBranches = false;

            public bool $canFees = false;
        };
        $ctx->courses = Course::query()->get()->keyBy(fn ($c) => strtoupper($c->code))->all();
        $ctx->programs = Program::query()->get()->keyBy(fn ($p) => strtoupper($p->code))->all();
        $ctx->feeTypes = FeeType::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtolower($code) => $id])->all();
        $ctx->paces = PacePlan::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtolower($code) => $id])->all();
        $ctx->branches = Branch::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $code) => [strtoupper($code) => $id])->all();
        $ctx->accessible = $this->tenant->accessibleBranchIds($user);
        $ctx->allBranches = $user->can('branches.view_all');
        $ctx->canFees = $user->can('fees.rates.manage');

        $out = [];
        foreach (CatalogSheets::ORDER as $key) {
            if (! isset($parsed['sheets'][$key])) {
                continue;
            }
            $headers = $parsed['headers'][$key] ?? [];
            $missing = array_diff(CatalogSheets::keyColumns($key) === ['code'] ? ['code'] : array_diff(CatalogSheets::required($key), ['amount']), $headers);
            $rows = match (true) {
                $missing !== [] => array_map(fn ($r) => $this->row($r, 'error', [], [__('Column ":c" is missing from this sheet.', ['c' => implode(', ', $missing)])]), $parsed['sheets'][$key]),
                $key === CatalogSheets::COURSES => $this->courses($parsed['sheets'][$key], $headers, $ctx),
                $key === CatalogSheets::PROGRAMS => $this->programs($parsed['sheets'][$key], $headers, $ctx),
                $key === CatalogSheets::PROGRAM_COURSES => $this->programCourses($parsed['sheets'][$key], $headers, $ctx),
                default => $this->feeRates($parsed['sheets'][$key], $headers, $ctx),
            };
            $counts = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];
            foreach ($rows as $r) {
                $counts[$r['action']]++;
            }
            $out[$key] = ['rows' => $rows, 'counts' => $counts];
        }

        $totals = ['create' => 0, 'update' => 0, 'unchanged' => 0, 'error' => 0];
        foreach ($out as $s) {
            foreach ($s['counts'] as $k => $n) {
                $totals[$k] += $n;
            }
        }

        return ['sheets' => $out, 'totals' => $totals];
    }

    /** Apply every valid row in one transaction (rows with errors are skipped). @return array<string, int> created / updated counts */
    public function commit(array $parsed, User $user, string $fileName): array
    {
        $analysis = $this->analyse($parsed, $user);
        $done = ['created' => 0, 'updated' => 0, 'skipped' => 0];
        $touched = [];

        try {
            DB::transaction(function () use ($analysis, &$done, &$touched) {
                $courseIds = Course::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $c) => [strtoupper($c) => $id])->all();
                $programIds = Program::query()->pluck('id', 'code')->mapWithKeys(fn ($id, $c) => [strtoupper($c) => $id])->all();

                foreach (CatalogSheets::ORDER as $key) {
                    $rows = $analysis['sheets'][$key]['rows'] ?? [];
                    if ($key === CatalogSheets::FEE_RATES) {
                        usort($rows, fn ($a, $b) => strcmp((string) ($a['_op']['from'] ?? ''), (string) ($b['_op']['from'] ?? '')));
                    }
                    foreach ($rows as $r) {
                        if ($r['action'] === 'error') {
                            $done['skipped']++;

                            continue;
                        }
                        if ($r['action'] === 'unchanged') {
                            continue;
                        }
                        $op = $r['_op'];
                        try {
                            match ($key) {
                                CatalogSheets::COURSES => $this->applyModel(Course::class, $op, $r['action'], $courseIds),
                                CatalogSheets::PROGRAMS => $this->applyModel(Program::class, $op, $r['action'], $programIds),
                                CatalogSheets::PROGRAM_COURSES => $this->applyLink($op, $courseIds, $programIds),
                                default => $this->applyRate($op, $r['action'], $courseIds, $programIds),
                            };
                        } catch (RuleViolation $e) {
                            throw new RuleViolation($e->reason, __('Row :row of :sheet: :msg', ['row' => $r['row'], 'sheet' => CatalogSheets::TITLES[$key], 'msg' => $e->getMessage()]));
                        }
                        $done[$r['action'] === 'create' ? 'created' : 'updated']++;
                        $touched[$key][] = $r['label'];
                    }
                }
            });
        } catch (RuleViolation $e) {
            throw $e;
        } catch (Throwable $e) {
            report($e);
            throw new RuleViolation('import_failed', __('The import was cancelled and nothing was saved. Export the catalogue again, copy your changes into it and try once more.'));
        }

        $this->audit->log('catalog.imported', null, ['file' => $fileName] + $done + ['codes' => array_map(fn ($l) => array_slice($l, 0, 100), $touched)]);

        return $done;
    }

    // ---------------------------------------------------------------- courses / programs

    private function courses(array $rows, array $headers, object $ctx): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            $errors = [];
            $d = $this->clean($r, $headers, ['code' => 'upper', 'credit_hours' => 'int', 'duration_value' => 'int', 'hours_per_day' => 'dec', 'nvqf_level' => 'int', 'is_active' => 'bool',
                'category' => 'lower', 'duration_unit' => 'lower', 'room_kind' => 'lower']);
            $code = $d['code'] ?? null;
            $existing = $code ? ($ctx->courses[$code] ?? null) : null;

            $v = Validator::make($d, array_intersect_key([
                'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/'],
                'name' => ['required', 'string', 'max:120'], 'name_ur' => ['nullable', 'string', 'max:120'],
                'credit_hours' => ['required', 'integer', 'between:1,2000'],
                'category' => ['nullable', Rule::in(CourseCategory::values())],
                'duration_value' => ['nullable', 'integer', 'between:1,400'], 'duration_unit' => ['nullable', Rule::in(['days', 'weeks', 'months'])],
                'hours_per_day' => ['nullable', 'numeric', 'gt:0', 'max:12'], 'room_kind' => ['nullable', Rule::in(RoomKind::values())],
                'nvqf_level' => ['nullable', 'integer', 'between:1,8'], 'software_version' => ['nullable', 'string', 'max:80'], 'is_active' => ['nullable', 'boolean'],
            ], $d + ($existing ? ['code' => 1] : array_flip(CatalogSheets::required(CatalogSheets::COURSES)))), ['code.regex' => __('code must be capital letters, numbers and dashes, e.g. WEB-101.')], $this->attributeNames());
            $errors = array_merge($errors, $v->errors()->all());

            $final = $existing ? array_merge($existing->only(['duration_value']) + ['duration_unit' => $existing->duration_unit?->value], $d) : $d;
            if ((($final['duration_value'] ?? null) === null) !== (($final['duration_unit'] ?? null) === null)) {
                $errors[] = __('Give both duration_value and duration_unit, or neither.');
            }
            if ($code && isset($seen[$code])) {
                $errors[] = __('Code :c appears twice in this sheet (first on row :r).', ['c' => $code, 'r' => $seen[$code]]);
            }
            $code && $seen[$code] ??= $r['_row'];

            if ($errors) {
                $out[] = $this->row($r, 'error', [], $errors, $code);

                continue;
            }
            $d['category'] ??= null;
            $payload = $this->payload($d, ['category', 'room_kind', 'duration_unit']);
            if ($existing === null) {
                $payload += ['is_active' => $d['is_active'] ?? true];
                $ctx->newCourses[$code] = true;
                $out[] = $this->row($r, 'create', [], [], $code, ['model' => $payload]);
            } else {
                $changes = $this->diff($existing, $payload);
                $out[] = $this->row($r, $changes ? 'update' : 'unchanged', $changes, [], $code, ['model' => $payload, 'id' => $existing->id]);
            }
        }

        return $out;
    }

    private function programs(array $rows, array $headers, object $ctx): array
    {
        $seen = [];
        $out = [];
        foreach ($rows as $r) {
            $d = $this->clean($r, $headers, ['code' => 'upper', 'duration_months' => 'int', 'nvqf_level' => 'int', 'is_active' => 'bool', 'kind' => 'lower', 'category' => 'lower', 'billing_mode' => 'lower']);
            $code = $d['code'] ?? null;
            $existing = $code ? ($ctx->programs[$code] ?? null) : null;
            $v = Validator::make($d, array_intersect_key([
                'code' => ['required', 'string', 'max:20', 'regex:/^[A-Z0-9][A-Z0-9-]*$/'],
                'name' => ['required', 'string', 'max:120'], 'name_ur' => ['nullable', 'string', 'max:120'],
                'kind' => ['required', Rule::in(ProgramKind::values())], 'duration_months' => ['nullable', 'integer', 'between:1,60'],
                'category' => ['nullable', Rule::in(CourseCategory::values())], 'billing_mode' => ['nullable', Rule::in(['per_course', 'single'])],
                'nvqf_level' => ['nullable', 'integer', 'between:1,8'], 'note' => ['nullable', 'string', 'max:255'], 'is_active' => ['nullable', 'boolean'],
            ], $d + ($existing ? ['code' => 1] : array_flip(CatalogSheets::required(CatalogSheets::PROGRAMS)))), ['code.regex' => __('code must be capital letters, numbers and dashes, e.g. WEB-101.')], $this->attributeNames());
            $errors = $v->errors()->all();
            if ($code && isset($seen[$code])) {
                $errors[] = __('Code :c appears twice in this sheet (first on row :r).', ['c' => $code, 'r' => $seen[$code]]);
            }
            $code && $seen[$code] ??= $r['_row'];
            if ($errors) {
                $out[] = $this->row($r, 'error', [], $errors, $code);

                continue;
            }
            $payload = $this->payload($d, ['category', 'billing_mode']);
            if ($existing === null) {
                $payload += ['is_active' => $d['is_active'] ?? true];
                $ctx->newPrograms[$code] = true;
                $out[] = $this->row($r, 'create', [], [], $code, ['model' => $payload]);
            } else {
                $changes = $this->diff($existing, $payload);
                $out[] = $this->row($r, $changes ? 'update' : 'unchanged', $changes, [], $code, ['model' => $payload, 'id' => $existing->id]);
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- programme composition

    private function programCourses(array $rows, array $headers, object $ctx): array
    {
        $existing = DB::table('program_courses')->where('company_id', $this->companyId())->get(['program_id', 'course_id', 'sequence']);
        $progCode = Program::query()->pluck('code', 'id')->map(fn ($c) => strtoupper($c))->all();
        $courseCode = Course::query()->pluck('code', 'id')->map(fn ($c) => strtoupper($c))->all();
        $links = [];
        $final = []; // program code => course code => sequence
        foreach ($existing as $e) {
            $final[$progCode[$e->program_id] ?? '?'][$courseCode[$e->course_id] ?? '?'] = (int) $e->sequence;
            $links[($progCode[$e->program_id] ?? '?').'|'.($courseCode[$e->course_id] ?? '?')] = true;
        }

        $out = [];
        $seen = [];
        $pending = [];
        foreach ($rows as $r) {
            $d = $this->clean($r, $headers, ['program_code' => 'upper', 'course_code' => 'upper', 'sequence' => 'int']);
            $errors = [];
            $p = $d['program_code'] ?? null;
            $c = $d['course_code'] ?? null;
            if (! $p || ! (isset($ctx->programs[$p]) || isset($ctx->newPrograms[$p]))) {
                $errors[] = __('Unknown program code ":c".', ['c' => $p]);
            }
            if (! $c || ! (isset($ctx->courses[$c]) || isset($ctx->newCourses[$c]))) {
                $errors[] = __('Unknown course code ":c".', ['c' => $c]);
            }
            if (($d['sequence'] ?? null) !== null && (! is_int($d['sequence']) || $d['sequence'] < 1 || $d['sequence'] > 200)) {
                $errors[] = __('sequence must be a whole number from 1 to 200.');
            }
            if ($p && $c && isset($seen["$p|$c"])) {
                $errors[] = __('This course is listed twice for the program (first on row :r).', ['r' => $seen["$p|$c"]]);
            }
            $p && $c && $seen["$p|$c"] ??= $r['_row'];
            if ($errors) {
                $out[] = $this->row($r, 'error', [], $errors, "$p / $c");

                continue;
            }
            $isNew = ! isset($links["$p|$c"]);
            $seq = $d['sequence'] ?? ($isNew ? null : ($final[$p][$c] ?? null));
            $pending[] = [count($out), $p, $c, $seq, $isNew, ($d['sequence'] ?? null) !== null];
            $out[] = $this->row($r, $isNew ? 'create' : 'unchanged', [], [], "$p / $c", ['program' => $p, 'course' => $c, 'sequence' => $seq]);
        }

        // resolve sequences: given ones first, missing ones are appended after the program's highest
        foreach ($pending as [$i, $p, $c, $seq, $isNew, $given]) {
            if ($seq === null) {
                $seq = (max($final[$p] ?? [0]) ?: 0) + 1;
            }
            if (isset($final[$p]) && array_search($seq, array_diff_key($final[$p], [$c => 1]), true) !== false && $given) {
                $out[$i]['action'] = 'error';
                $out[$i]['errors'] = [__('Sequence :n is already used by another course of :p in this file or the system.', ['n' => $seq, 'p' => $p])];

                continue;
            }
            $old = $final[$p][$c] ?? null;
            $final[$p][$c] = $seq;
            $out[$i]['_op']['sequence'] = $seq;
            if (! $isNew && $given && $old !== $seq) {
                $out[$i]['action'] = 'update';
                $out[$i]['changes'] = [['field' => 'sequence', 'old' => (string) $old, 'new' => (string) $seq]];
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- fee rates

    private function feeRates(array $rows, array $headers, object $ctx): array
    {
        if (! $ctx->canFees) {
            return array_map(fn ($r) => $this->row($r, 'error', [], [__('You may not change fee rates.')]), $rows);
        }
        $out = [];
        $seen = [];
        foreach ($rows as $r) {
            $d = $this->clean($r, $headers, ['fee_type' => 'lower', 'course_code' => 'upper', 'program_code' => 'upper', 'pace_code' => 'lower', 'branch_code' => 'upper',
                'amount' => 'dec', 'effective_from' => 'date', 'effective_to' => 'date']);
            $errors = [];
            $type = $d['fee_type'] ?? null;
            $c = $d['course_code'] ?? null;
            $p = $d['program_code'] ?? null;
            $label = trim(($type ?? '?').' '.($c ?? $p ?? __('all')).' '.($d['effective_from'] ?? ''));

            if (! $type || ! isset($ctx->feeTypes[$type])) {
                $errors[] = __('Unknown fee type ":c" (use the fee type code, e.g. tuition).', ['c' => $type]);
            }
            if ($c && $p) {
                $errors[] = __('A rate belongs to a course or to a program, not both.');
            }
            if ($c && ! (isset($ctx->courses[$c]) || isset($ctx->newCourses[$c]))) {
                $errors[] = __('Unknown course code ":c".', ['c' => $c]);
            }
            if ($p && ! (isset($ctx->programs[$p]) || isset($ctx->newPrograms[$p]))) {
                $errors[] = __('Unknown program code ":c".', ['c' => $p]);
            }
            if (($d['pace_code'] ?? null) && ! isset($ctx->paces[$d['pace_code']])) {
                $errors[] = __('Unknown pace code ":c".', ['c' => $d['pace_code']]);
            }
            $branch = $d['branch_code'] ?? null;
            if ($branch && ! isset($ctx->branches[$branch])) {
                $errors[] = __('Unknown branch code ":c".', ['c' => $branch]);
            } elseif ($branch && ! in_array($ctx->branches[$branch], $ctx->accessible, true)) {
                $errors[] = __('You cannot change rates of branch :c.', ['c' => $branch]);
            } elseif (! $branch && ! $ctx->allBranches) {
                $errors[] = __('Only head office can change rates of all branches: give a branch_code.');
            }
            $amount = $d['amount'] ?? null;
            if ($amount === null || ! is_numeric($amount) || $amount < 0 || $amount > 99999999) {
                $errors[] = __('amount must be a number from 0 to 99,999,999.');
            }
            if (! ($d['effective_from'] ?? null) || str_starts_with((string) $d['effective_from'], '!')) {
                $errors[] = __('effective_from must be a date such as 2027-01-31.');
            }
            if (($d['effective_to'] ?? null) && (str_starts_with((string) $d['effective_to'], '!') || ($d['effective_from'] ?? '') > $d['effective_to'])) {
                $errors[] = __('effective_to must be a date on or after effective_from.');
            }
            $dupKey = implode('|', [$type, $c, $p, $d['pace_code'] ?? '', $branch ?? '', $d['effective_from'] ?? '']);
            if (isset($seen[$dupKey])) {
                $errors[] = __('This fee and start date appear twice (first on row :r).', ['r' => $seen[$dupKey]]);
            }
            $seen[$dupKey] ??= $r['_row'];

            if ($errors) {
                $out[] = $this->row($r, 'error', [], $errors, $label);

                continue;
            }

            $key = RateKey::normalise(['fee_type_id' => $ctx->feeTypes[$type], 'course_id' => $c && isset($ctx->courses[$c]) ? $ctx->courses[$c]->id : null,
                'program_id' => $p && isset($ctx->programs[$p]) ? $ctx->programs[$p]->id : null, 'pace_plan_id' => ($d['pace_code'] ?? null) ? $ctx->paces[$d['pace_code']] : null,
                'branch_id' => $branch ? $ctx->branches[$branch] : null]);
            $newScope = ($c && isset($ctx->newCourses[$c])) || ($p && isset($ctx->newPrograms[$p]));
            $existing = $newScope ? null : RateKey::constrain(FeeRate::query(), $key)->whereDate('effective_from', $d['effective_from'])->first();
            $op = ['key' => $key, 'course' => $c, 'program' => $p, 'amount' => number_format((float) $amount, 2, '.', ''), 'from' => $d['effective_from'], 'to' => $d['effective_to'] ?? null, 'reason' => $d['reason'] ?? null];

            if ($existing === null) {
                $out[] = $this->row($r, 'create', [], [], $label, $op);

                continue;
            }
            if (abs((float) $existing->amount - (float) $amount) < 0.005) {
                $out[] = $this->row($r, 'unchanged', [], [], $label, $op + ['id' => $existing->id]);
            } elseif ($this->rates->isUsed($existing)) {
                $out[] = $this->row($r, 'error', [], [__('This rate was already used on invoices, so it is history. Add a row with a later effective_from instead.')], $label);
            } else {
                $out[] = $this->row($r, 'update', [['field' => 'amount', 'old' => (string) $existing->amount, 'new' => $op['amount']]], [], $label, $op + ['id' => $existing->id]);
            }
        }

        return $out;
    }

    // ---------------------------------------------------------------- apply

    private function applyModel(string $class, array $op, string $action, array &$ids): void
    {
        $payload = $op['model'];
        if ($action === 'create') {
            $m = new $class;
            $m->fill($payload)->save();
            $ids[strtoupper($m->code)] = $m->id;
        } else {
            $m = $class::query()->findOrFail($op['id']);
            $m->fill($payload)->save();
        }
    }

    private function applyLink(array $op, array $courseIds, array $programIds): void
    {
        $company = $this->companyId();
        $program = $programIds[$op['program']] ?? throw new RuleViolation('import_ref', __('Unknown program :c.', ['c' => $op['program']]));
        $course = $courseIds[$op['course']] ?? throw new RuleViolation('import_ref', __('Unknown course :c.', ['c' => $op['course']]));
        $exists = DB::table('program_courses')->where('company_id', $company)->where('program_id', $program)->where('course_id', $course)->first();
        if ($exists) {
            DB::table('program_courses')->where('id', $exists->id)->update(['sequence' => $op['sequence'], 'updated_at' => now()]);
        } else {
            DB::table('program_courses')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company, 'program_id' => $program, 'course_id' => $course,
                'sequence' => $op['sequence'], 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    private function applyRate(array $op, string $action, array $courseIds, array $programIds): void
    {
        $key = $op['key'];
        $key['course_id'] ??= $op['course'] ? ($courseIds[$op['course']] ?? null) : null;
        $key['program_id'] ??= $op['program'] ? ($programIds[$op['program']] ?? null) : null;
        if ($action === 'update') {
            $this->rates->correct(FeeRate::query()->findOrFail($op['id']), $op['amount'], $op['reason']);

            return;
        }
        $this->rates->add($key, $op['amount'], $op['from'], $op['to'], $op['reason'] ?? __('Imported from spreadsheet'), $this->tenant->user());
    }

    // ---------------------------------------------------------------- helpers

    /** @param array<string, string> $types column => cast; only columns present in the file are returned. */
    private function clean(array $row, array $headers, array $types): array
    {
        $out = [];
        foreach ($headers as $h) {
            $v = $row[$h] ?? null;
            $t = $types[$h] ?? null;
            if ($v !== null && $t !== null) {
                $v = match ($t) {
                    'upper' => strtoupper(trim((string) $v)),
                    'lower' => strtolower(trim((string) $v)),
                    'int' => is_numeric($v) && (float) $v == floor((float) $v) ? (int) $v : (string) $v,
                    'dec' => is_numeric($v) ? (float) $v : (string) $v,
                    'bool' => match (strtolower(trim((string) $v))) {
                        'yes', 'y', 'true', '1', 'active' => true, 'no', 'n', 'false', '0', 'inactive' => false, default => (string) $v
                    },
                    'date' => $this->date((string) $v),
                };
            }
            $out[$h] = is_string($v) && $v === '' ? null : $v;
        }

        return $out;
    }

    private function date(string $v): string
    {
        $v = trim($v);
        try {
            if (is_numeric($v) && (float) $v > 20000 && (float) $v < 80000) {
                return CarbonImmutable::create(1899, 12, 30)->addDays((int) $v)->toDateString();
            }
            // checkdate: PHP would turn 31 February into 3 March
            if (preg_match('/^(\d{4})-(\d{2})-(\d{2})/', $v, $m) && checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
                return $m[0];
            }
            if (preg_match('/^(\d{1,2})[\/\-.](\d{1,2})[\/\-.](\d{4})$/', $v, $m) && checkdate((int) $m[2], (int) $m[1], (int) $m[3])) {
                return sprintf('%04d-%02d-%02d', $m[3], $m[2], $m[1]);
            }
            if (preg_match('/^(\d{1,2})[ \-][A-Za-z]{3,9}[ \-]\d{4}$/', $v, $m) && ($d = CarbonImmutable::parse($v))->day === (int) $m[1]) {
                return $d->toDateString();
            }
        } catch (Throwable) {
        }

        return '!'.$v;
    }

    /** Drop the identity column of the update payload and map empties to null (a blank cell clears an optional column). */
    private function payload(array $d, array $enumCols): array
    {
        $p = $d;
        foreach (['is_active'] as $k) {
            if (array_key_exists($k, $p) && $p[$k] === null) {
                unset($p[$k]);
            }
        }
        foreach ($enumCols as $c) {
            if (array_key_exists($c, $p) && $p[$c] === null && in_array($c, ['category', 'billing_mode'], true)) {
                unset($p[$c]); // NOT NULL columns keep their value when the cell is blank
            }
        }

        return $p;
    }

    /** @return list<array{field: string, old: string, new: string}> */
    private function diff(object $model, array $payload): array
    {
        $changes = [];
        foreach ($payload as $k => $v) {
            if ($k === 'code') {
                continue;
            }
            $old = $model->{$k} ?? null;
            $old = $old instanceof \BackedEnum ? $old->value : $old;
            $same = is_bool($v) ? (bool) $old === $v : ((string) ($old ?? '') === (string) ($v ?? '') || (is_numeric($old) && is_numeric($v) && (float) $old == (float) $v));
            if (! $same) {
                $changes[] = ['field' => $k, 'old' => (string) ($old ?? ''), 'new' => is_bool($v) ? ($v ? 'yes' : 'no') : (string) ($v ?? '')];
            }
        }

        return $changes;
    }

    private function row(array $r, string $action, array $changes, array $errors, ?string $label = null, array $op = []): array
    {
        return ['row' => $r['_row'] ?? 0, 'label' => $label ?? (string) ($r['code'] ?? $r['program_code'] ?? $r['fee_type'] ?? '?'), 'action' => $action,
            'changes' => $changes, 'errors' => $errors, '_op' => $op];
    }

    private function companyId(): string
    {
        return $this->tenant->companyId() ?? abort(403);
    }

    private function attributeNames(): array
    {
        return ['credit_hours' => 'credit_hours', 'duration_value' => 'duration_value', 'hours_per_day' => 'hours_per_day', 'nvqf_level' => 'nvqf_level', 'duration_months' => 'duration_months'];
    }
}
