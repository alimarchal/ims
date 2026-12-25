<?php

namespace App\Services\Reporting\Builder;

use App\Enums\PaymentMethod;
use App\Services\Dashboard\DashboardScope;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * Turns a saved definition (source, columns, filters, group, aggregates, sort) into ONE query over Sources::base(). Everything the
 * user sends is a key looked up in the whitelist or a bound value; unknown keys are refused (422), never passed to SQL.
 *
 * Definition:
 *   source: students|enrollments|...      columns: [field]            (list mode)
 *   filters: [{field, op, value}]         group: [{field, grain?}]   (summary mode: grain day|month|year for dates)
 *   aggregates: [{fn: count|sum|avg|min|max, field?}]                sort: {key, dir: asc|desc}
 */
final class ReportBuilder
{
    public const OPS = [
        'text' => ['eq', 'contains', 'starts', 'empty', 'not_empty'],
        'number' => ['eq', 'gt', 'gte', 'lt', 'lte', 'between'],
        'money' => ['eq', 'gt', 'gte', 'lt', 'lte', 'between'],
        'date' => ['eq', 'between', 'before', 'after', 'last_days', 'this_month'],
        'enum' => ['in', 'not_in'],
        'bool' => ['is'],
    ];

    public const FNS = ['count', 'sum', 'avg', 'min', 'max'];

    public const MAX_COLUMNS = 20;

    /** @var array<string, mixed> */
    public array $def;

    public function __construct(array $definition, private readonly DashboardScope $scope)
    {
        $this->def = self::normalize($definition);
    }

    /**
     * Validate a definition against the whitelist; returns the clean copy (only known keys).
     *
     * @return array<string, mixed>
     */
    public static function normalize(array $d): array
    {
        $fail = fn (string $key, string $msg) => throw ValidationException::withMessages([$key => $msg]);
        $source = $d['source'] ?? null;
        if (! in_array($source, Sources::KEYS, true)) {
            $fail('source', __('Choose what to report on.'));
        }
        $fields = Sources::fields($source);
        $known = fn ($f) => is_string($f) && isset($fields[$f]);

        $group = [];
        foreach (array_slice((array) ($d['group'] ?? []), 0, 3) as $i => $g) {
            $field = is_array($g) ? ($g['field'] ?? null) : $g;
            $known($field) || $fail("group.$i", __('Unknown field.'));
            $grain = $fields[$field]['type'] === 'date' && in_array($g['grain'] ?? null, ['day', 'month', 'year'], true) ? $g['grain'] : null;
            $group[] = ['field' => $field] + ($grain ? ['grain' => $grain] : []);
        }

        $aggregates = [];
        foreach (array_slice((array) ($d['aggregates'] ?? []), 0, 6) as $i => $a) {
            $fn = $a['fn'] ?? null;
            in_array($fn, self::FNS, true) || $fail("aggregates.$i", __('Unknown calculation.'));
            $field = $a['field'] ?? null;
            if ($fn !== 'count') {
                ($known($field) && in_array($fields[$field]['type'], ['number', 'money'], true)) || $fail("aggregates.$i", __('Choose a number or amount field.'));
            } elseif ($field !== null && ! $known($field)) {
                $fail("aggregates.$i", __('Unknown field.'));
            }
            $aggregates[] = ['fn' => $fn] + ($fn !== 'count' || $field ? ['field' => $field] : []);
        }
        if ($group !== [] && $aggregates === []) {
            $aggregates = [['fn' => 'count']];
        }

        $columns = array_values(array_unique(array_filter((array) ($d['columns'] ?? []), $known)));
        if ($group === [] && $columns === []) {
            $fail('columns', __('Choose at least one column.'));
        }
        $columns = array_slice($columns, 0, self::MAX_COLUMNS);

        $filters = [];
        foreach (array_slice((array) ($d['filters'] ?? []), 0, 12) as $i => $f) {
            $field = $f['field'] ?? null;
            $known($field) || $fail("filters.$i", __('Unknown field.'));
            $type = $fields[$field]['type'];
            $op = $f['op'] ?? null;
            in_array($op, self::OPS[$type], true) || $fail("filters.$i", __('This condition does not fit the field.'));
            $filters[] = ['field' => $field, 'op' => $op, 'value' => self::cleanValue($type, $op, $f['value'] ?? null, $fields[$field]['options'] ?? null, "filters.$i")];
        }

        $sortKeys = $group === [] ? $columns : [...array_column($group, 'field'), ...array_keys(self::aggregateKeys($aggregates))];
        $sortKey = in_array($d['sort']['key'] ?? null, $sortKeys, true) ? $d['sort']['key'] : ($sortKeys[0] ?? null);

        return ['source' => $source, 'columns' => $group === [] ? $columns : [], 'filters' => $filters, 'group' => $group, 'aggregates' => $group === [] ? [] : $aggregates,
            'sort' => ['key' => $sortKey, 'dir' => ($d['sort']['dir'] ?? 'asc') === 'desc' ? 'desc' : 'asc']];
    }

    /** Output columns: [{key, label, type}]. @return list<array<string, mixed>> */
    public function columns(): array
    {
        $fields = Sources::fields($this->def['source']);
        if ($this->def['group'] === []) {
            return array_map(fn ($k) => ['key' => $k, 'label' => $fields[$k]['label'], 'type' => $fields[$k]['type']], $this->def['columns']);
        }
        $out = array_map(fn ($g) => ['key' => $g['field'], 'label' => $fields[$g['field']]['label'], 'type' => isset($g['grain']) && $g['grain'] !== 'day' ? 'text' : $fields[$g['field']]['type']], $this->def['group']);
        foreach (self::aggregateKeys($this->def['aggregates']) as $key => $a) {
            $f = isset($a['field']) ? $fields[$a['field']] : null;
            $names = ['count' => ['Count', 'تعداد'], 'sum' => ['Total', 'کل'], 'avg' => ['Average', 'اوسط'], 'min' => ['Lowest', 'کم از کم'], 'max' => ['Highest', 'زیادہ سے زیادہ']][$a['fn']];
            $out[] = ['key' => $key, 'label' => ['en' => trim($names[0].' '.($f['label']['en'] ?? '')), 'ur' => trim($names[1].' '.($f['label']['ur'] ?? ''))],
                'type' => $a['fn'] === 'count' ? 'number' : ($a['fn'] === 'avg' && $f['type'] === 'number' ? 'number' : $f['type'])];
        }

        return $out;
    }

    /** Turns a database row into an array that says "Paid" or "ادا شدہ" where the column holds a code. @return \Closure(object): array<string, mixed> */
    public function words(): \Closure
    {
        $codes = array_column(array_filter($this->columns(), fn ($c) => $c['type'] === 'enum'), 'key');

        return function (object $row) use ($codes): array {
            $row = (array) $row;
            foreach ($codes as $key) {
                $row[$key] = $row[$key] === null ? null : __(PaymentMethod::tryFrom((string) $row[$key])?->label() ?? Str::ucfirst(str_replace('_', ' ', (string) $row[$key])));
            }

            return $row;
        };
    }

    /** The final query (sorted, unpaginated). */
    public function query(): Builder
    {
        $src = $this->def['source'];
        $q = Sources::base($src, $this->scope);
        $sql = fn (string $f) => Sources::sql($src, $f, $this->scope);

        foreach ($this->def['filters'] as $f) {
            $this->applyFilter($q, $sql($f['field']), $f['op'], $f['value']);
        }

        if ($this->def['group'] === []) {
            $sel = array_map(fn ($k) => $sql($k).' as "'.$k.'"', $this->def['columns']);
            $q->selectRaw(implode(', ', $sel));
        } else {
            // the values first, then the groups over them: a value may be a sub-query, which MySQL does not accept in GROUP BY
            $used = array_unique(array_filter([...array_column($this->def['group'], 'field'), ...array_column($this->def['aggregates'], 'field')]));
            $q = DB::query()->fromSub($q->selectRaw(implode(', ', array_map(fn ($k) => $sql($k).' as "'.$k.'"', $used))), 'v');
            $sel = [];
            $by = [];
            foreach ($this->def['group'] as $g) {
                $expr = 'v."'.$g['field'].'"';
                $expr = match ($g['grain'] ?? null) {
                    'month' => Sql::yearMonth($expr), 'year' => Sql::year($expr), default => $expr
                };
                $sel[] = $expr.' as "'.$g['field'].'"';
                $by[] = $expr;
            }
            foreach (self::aggregateKeys($this->def['aggregates']) as $key => $a) {
                $inner = isset($a['field']) ? 'v."'.$a['field'].'"' : '*';
                $sel[] = match ($a['fn']) {
                    'count' => isset($a['field']) ? "count(distinct $inner)" : 'count(*)',
                    'avg' => "round(avg($inner), 2)",
                    default => "{$a['fn']}($inner)",
                }.' as "'.$key.'"';
            }
            $q->selectRaw(implode(', ', $sel))->groupByRaw(implode(', ', $by));
        }

        $out = DB::query()->fromSub($q, 'r');
        if ($this->def['sort']['key']) {
            $key = 'r."'.$this->def['sort']['key'].'"';
            $out->orderByRaw("$key is null, $key ".$this->def['sort']['dir']);
        }

        return $out;
    }

    /** @return array{rows: list<array<string, mixed>>, total: int, page: int, per_page: int, totals: array<string, mixed>} */
    public function page(int $page = 1, int $perPage = 50): array
    {
        $q = $this->query();
        $total = (int) DB::query()->fromSub($this->query()->reorder(), 'c')->count();
        $rows = $q->forPage(max(1, $page), $perPage)->get()->map($this->words())->all();

        return ['rows' => $rows, 'total' => $total, 'page' => max(1, $page), 'per_page' => $perPage, 'totals' => $this->totals()];
    }

    /** Sum of every money / number column (count included), over ALL rows. @return array<string, mixed> */
    public function totals(): array
    {
        $cols = array_filter($this->columns(), fn ($c) => in_array($c['type'], ['money', 'number'], true) && ! $this->isAverage($c['key']));
        if ($cols === []) {
            return [];
        }
        $sel = implode(', ', array_map(fn ($c) => 'sum(t."'.$c['key'].'") as "'.$c['key'].'"', $cols));

        return (array) DB::query()->fromSub($this->query()->reorder(), 't')->selectRaw($sel)->first();
    }

    /** @param list<array<string, mixed>> $aggregates @return array<string, array<string, mixed>> */
    private static function aggregateKeys(array $aggregates): array
    {
        $out = [];
        foreach ($aggregates as $a) {
            $out[$a['fn'].'_'.($a['field'] ?? 'rows')] = $a;
        }

        return $out;
    }

    private function isAverage(string $key): bool
    {
        return str_starts_with($key, 'avg_') || str_starts_with($key, 'min_') || str_starts_with($key, 'max_') || in_array($key, ['age', 'sequence', 'hours', 'attendance_pct', 'days_overdue'], true);
    }

    private function applyFilter(Builder $q, string $expr, string $op, mixed $v): void
    {
        $today = $this->scope->today;
        match ($op) {
            'eq' => $q->whereRaw("$expr = ?", [$v]),
            'contains' => $q->whereRaw('lower('.Sql::text($expr).') like ?', ['%'.addcslashes(mb_strtolower((string) $v), '%_\\').'%']),
            'starts' => $q->whereRaw('lower('.Sql::text($expr).') like ?', [addcslashes(mb_strtolower((string) $v), '%_\\').'%']),
            'empty' => $q->whereRaw('coalesce('.Sql::text($expr).", '') = ''"),
            'not_empty' => $q->whereRaw('coalesce('.Sql::text($expr).", '') <> ''"),
            'gt' => $q->whereRaw("$expr > ?", [$v]),
            'gte' => $q->whereRaw("$expr >= ?", [$v]),
            'lt' => $q->whereRaw("$expr < ?", [$v]),
            'lte' => $q->whereRaw("$expr <= ?", [$v]),
            'between' => $q->whereRaw("$expr between ? and ?", $v),
            'before' => $q->whereRaw("$expr < ?", [$v]),
            'after' => $q->whereRaw("$expr > ?", [$v]),
            'last_days' => $q->whereRaw("$expr between ? and ?", [$today->subDays((int) $v)->toDateString(), $today->toDateString()]),
            'this_month' => $q->whereRaw("$expr between ? and ?", [$today->startOfMonth()->toDateString(), $today->endOfMonth()->toDateString()]),
            'in' => $q->whereRaw("$expr in (".implode(', ', array_fill(0, count($v), '?')).')', $v),
            'not_in' => $q->whereRaw('coalesce('.Sql::text($expr).", '') not in (".implode(', ', array_fill(0, count($v), '?')).')', $v),
            'is' => $q->whereRaw($v ? "coalesce($expr, false)" : "not coalesce($expr, false)"),
        };
    }

    /** @param list<string>|null $options */
    private static function cleanValue(string $type, string $op, mixed $v, ?array $options, string $key): mixed
    {
        $fail = fn () => throw ValidationException::withMessages([$key => __('Enter a valid value.')]);
        $date = function ($x) use ($fail) {
            is_string($x) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $x) === 1 && checkdate((int) substr($x, 5, 2), (int) substr($x, 8, 2), (int) substr($x, 0, 4)) || $fail();

            return $x;
        };
        $num = fn ($x) => is_numeric($x) ? (string) (0 + $x) : $fail();

        return match (true) {
            in_array($op, ['empty', 'not_empty', 'this_month'], true) => null,
            $op === 'last_days' => is_numeric($v) && (int) $v >= 0 && (int) $v <= 3660 ? (int) $v : $fail(),
            $op === 'between' => is_array($v) && count($v) === 2 ? array_map($type === 'date' ? $date : $num, array_values($v)) : $fail(),
            $type === 'date' => $date($v),
            in_array($type, ['number', 'money'], true) => $num($v),
            $type === 'enum' => is_array($v) && $v !== [] && array_diff($v, $options ?? []) === [] ? array_values($v) : $fail(),
            $type === 'bool' => (bool) $v,
            default => is_scalar($v) && mb_strlen((string) $v) <= 100 ? (string) $v : $fail(),
        };
    }
}
