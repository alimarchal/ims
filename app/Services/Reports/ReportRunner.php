<?php

namespace App\Services\Reports;

use App\Models\User;
use App\Services\Dashboard\DashboardScope;
use Carbon\CarbonImmutable;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Sanitises filters (whitelist by the report's own schema), sorts, paginates, totals and streams a Report. */
final class ReportRunner
{
    public function __construct(private readonly Report $report) {}

    public function context(User $user, array $raw): ReportContext
    {
        $scope = DashboardScope::forUser($user);
        // pass 1 without option lists (cheap): branch is needed first because option lists are scoped by it
        $probe = new ReportContext($scope, $this->sanitize($raw, []), $user);
        $schema = $this->report->filters($probe);

        return new ReportContext($scope, $this->sanitize($raw, $schema), $user);
    }

    /** @param array<string, mixed> $raw @param list<array<string, mixed>> $schema @return array<string, string> */
    public function sanitize(array $raw, array $schema): array
    {
        $out = [];
        $defs = collect($schema)->keyBy('key');
        foreach ($raw as $k => $v) {
            if (! is_string($k) || ! is_scalar($v) || strlen((string) $v) > 200) {
                continue;
            }
            $v = trim((string) $v);
            if ($v === '') {
                continue;
            }
            if ($k === 'branch') {
                if (Str::isUuid($v)) {
                    $out['branch'] = $v;
                }

                continue;
            }
            if ($k === 'q') {
                $out['q'] = mb_substr($v, 0, 60);

                continue;
            }
            if ($k === 'from' || $k === 'to' || $k === 'as_of') {
                if (preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) && $this->validDate($v)) {
                    $out[$k] = $v;
                }

                continue;
            }
            $def = $defs->get($k);
            if ($def === null) {
                continue;
            }
            $values = $def['type'] === 'multiselect' ? array_filter(explode(',', $v)) : [$v];
            $allowed = isset($def['options']) ? array_column($def['options'], 'value') : null;
            $clean = array_values(array_filter($values, fn ($x) => match ($def['type']) {
                'number' => is_numeric($x) && (float) $x >= 0,
                'boolean' => $x === '1',
                'text' => true,
                default => $allowed !== null ? in_array($x, $allowed, true) : (bool) preg_match('/^[\w.\-:+]{1,64}$/', $x),
            }));
            if ($clean !== []) {
                $out[$k] = implode(',', $clean);
            }
        }

        return $out;
    }

    private function validDate(string $v): bool
    {
        try {
            return CarbonImmutable::createFromFormat('!Y-m-d', $v)?->format('Y-m-d') === $v;
        } catch (\Throwable) {
            return false;
        }
    }

    /** The report query wrapped as `t` with a validated ORDER BY (unknown sort keys fall back to the default). */
    public function ordered(ReportContext $c, ?string $sort): Builder
    {
        $keys = array_column($this->report->columns($c), 'key');
        $sort = $sort !== null && in_array(ltrim($sort, '-'), $keys, true) ? $sort : $this->report->defaultSort();
        $col = ltrim($sort, '-');
        $dir = str_starts_with($sort, '-') ? 'desc' : 'asc';
        if (! in_array($col, $keys, true)) {
            $col = $keys[0];
        }

        // empty values last, or first when descending, on every database
        return DB::query()->fromSub($this->report->query($c), 't')->orderByRaw("(t.\"$col\" is null) $dir, t.\"$col\" $dir")->orderBy('t.row_key');
    }

    /** @return array{rows: list<array<string, mixed>>, meta: array<string, int|null>, totals: array<string, string|int>} */
    public function page(ReportContext $c, ?string $sort, int $page, int $perPage): array
    {
        $base = $this->ordered($c, $sort);
        $total = (clone $base)->reorder()->count();
        $page = max(1, min($page, max(1, (int) ceil($total / $perPage))));
        $rows = (clone $base)->forPage($page, $perPage)->get()->map($this->named($c))->all();
        $from = $total === 0 ? null : ($page - 1) * $perPage + 1;

        return [
            'rows' => $rows,
            'meta' => ['current_page' => $page, 'last_page' => max(1, (int) ceil($total / $perPage)), 'per_page' => $perPage, 'total' => $total, 'from' => $from, 'to' => $from === null ? null : $from + count($rows) - 1],
            'totals' => $this->totals($c),
        ];
    }

    /** Turns a database row into an array with readable names in the columns that hold codes (`names` of the column). @return \Closure(object): array<string, mixed> */
    public function named(ReportContext $c): \Closure
    {
        $names = array_filter(array_column($this->report->columns($c), 'names', 'key'));

        return function (object $row) use ($names): array {
            $row = (array) $row;
            foreach ($names as $key => $labels) {
                $row[$key] = $labels[$row[$key]] ?? $row[$key];
            }

            return $row;
        };
    }

    /** @return array<string, string|int> sums of the `total` columns over the WHOLE filtered result */
    public function totals(ReportContext $c): array
    {
        $cols = array_values(array_filter($this->report->columns($c), fn ($col) => ! empty($col['total'])));
        if ($cols === []) {
            return [];
        }
        $select = implode(', ', array_map(fn ($col) => 'coalesce(sum(t."'.preg_replace('/\W/', '', $col['key']).'"), 0) as "'.preg_replace('/\W/', '', $col['key']).'"', $cols));
        $row = (array) DB::query()->fromSub($this->report->query($c), 't')->selectRaw($select)->first();

        $out = [];
        foreach ($cols as $col) {
            $out[$col['key']] = $col['type'] === 'money' ? number_format((float) $row[$col['key']], 2, '.', '') : (int) round((float) $row[$col['key']]);
        }

        return array_replace($out, $this->report->ownTotals($c));
    }

    /** CSV text cells must not start a formula in Excel/Sheets. */
    public static function csvCell(mixed $v, string $type): string
    {
        $s = (string) ($v ?? '');
        if ($type === 'text' && $s !== '' && in_array($s[0], ['=', '+', '-', '@', "\t", "\r"], true)) {
            return "'".$s;
        }

        return $s;
    }
}
