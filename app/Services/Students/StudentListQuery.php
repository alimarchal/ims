<?php

namespace App\Services\Students;

use App\Models\Student\Student;
use App\Models\User;
use App\Support\Database\Sql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Query\Builder as Base;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\AllowedSort;
use Spatie\QueryBuilder\QueryBuilder;

/**
 * Student list / export query (Spatie allow-lists). Every filter is index-friendly:
 * status/branch/district/gender on students_* btree indexes, admitted range on the list indexes, name search on the trigram index,
 * program via enrollments_program_fk_idx, has-dues via invoices_student_fk_idx. Tenancy + teacher restriction applied first.
 */
final class StudentListQuery
{
    public const SORTS = ['admitted_on', 'name', 'admission_no'];

    public static function build(Request $request, User $user): QueryBuilder
    {
        $base = StudentAccess::scope(Student::query(), $user);
        $uuids = fn ($v) => array_values(array_filter((array) $v, fn ($id) => is_string($id) && Str::isUuid($id)));

        return QueryBuilder::for($base, $request)
            ->allowedFilters([
                AllowedFilter::callback('q', fn (Builder $q, $v) => self::search($q, is_array($v) ? implode(' ', $v) : (string) $v)),
                AllowedFilter::callback('status', fn (Builder $q, $v) => $q->whereIn('students.status_id', $uuids($v))),
                AllowedFilter::callback('branch', fn (Builder $q, $v) => $q->whereIn('students.branch_id', $uuids($v))),
                AllowedFilter::callback('district', fn (Builder $q, $v) => $q->whereIn('students.district_id', $uuids($v))),
                AllowedFilter::callback('gender', fn (Builder $q, $v) => $q->whereIn('students.gender', array_intersect((array) $v, ['male', 'female', 'other']))),
                AllowedFilter::callback('program', fn (Builder $q, $v) => $q->whereExists(fn (Base $e) => $e->selectRaw('1')->from('enrollments as e')
                    ->whereColumn('e.student_id', 'students.id')->whereColumn('e.company_id', 'students.company_id')
                    ->whereIn('e.program_id', $uuids($v)))),
                AllowedFilter::callback('admitted_from', fn (Builder $q, $v) => self::date($v) ? $q->where('students.admitted_on', '>=', self::date($v)) : $q),
                AllowedFilter::callback('admitted_to', fn (Builder $q, $v) => self::date($v) ? $q->where('students.admitted_on', '<=', self::date($v)) : $q),
                AllowedFilter::callback('has_dues', fn (Builder $q, $v) => filter_var($v, FILTER_VALIDATE_BOOLEAN) ? $q->whereExists(fn (Base $i) => $i->selectRaw('1')
                    ->from('invoices as i')->whereColumn('i.student_id', 'students.id')->whereColumn('i.company_id', 'students.company_id')
                    ->whereIn('i.status', ['issued', 'partial'])->where('i.balance', '>', 0)) : $q),
                AllowedFilter::callback('archived', function (Builder $q, $v) use ($user) {
                    if (filter_var($v, FILTER_VALIDATE_BOOLEAN) && $user->can('students.delete')) {
                        $q->onlyTrashed();
                    }
                }),
            ])
            ->allowedSorts([
                AllowedSort::field('admitted_on', 'students.admitted_on'),
                AllowedSort::field('admission_no', 'students.admission_no'),
                AllowedSort::callback('name', fn (Builder $q, bool $desc) => $q->orderBy('students.first_name', $desc ? 'desc' : 'asc')->orderByRaw(Sql::order('students.last_name', $desc))),
            ])
            ->defaultSort('-admitted_on');
    }

    /**
     * Student::search() (admission no / CNIC / phone prefix, name substring) plus a typo-tolerant match on the name ("studnt"
     * finds "Student"): pg_trgm word similarity (students_name_trgm_idx) on PostgreSQL, one wrong letter on MariaDB/MySQL.
     */
    public static function search(Builder $q, string $term): void
    {
        $term = trim(mb_substr($term, 0, 80));
        $lower = mb_strtolower($term);
        $letters = preg_match_all('/\p{L}/u', $lower);

        if ($term === '' || $letters < 4) { // numbers / CNIC / phone / short prefixes: exact paths only
            $q->search($term);

            return;
        }

        $name = "lower(students.first_name || ' ' || coalesce(students.last_name, ''))";
        $q->where(fn (Builder $w) => $w->search($term)
            ->orWhereRaw(Sql::pick("? <% {$name}", "{$name} REGEXP ?"), [Sql::pick($lower, self::oneTypo($lower))]));
    }

    /** Pattern for words that start like $term with one letter wrong, missing, extra or swapped with the next one. */
    private static function oneTypo(string $term): string
    {
        $c = array_map(fn (string $x) => preg_match('/[\p{L}\p{N} ]/u', $x) ? $x : '.', mb_str_split(mb_substr($term, 0, 30)));
        $forms = [];
        for ($i = 1, $n = count($c); $i < $n; $i++) {
            [$start, $rest] = [implode('', array_slice($c, 0, $i)), implode('', array_slice($c, $i + 1))];
            array_push($forms, $start.'.?'.$rest, $start.'.'.$c[$i].$rest);
            if ($i < $n - 1) {
                $forms[] = $start.$c[$i + 1].$c[$i].mb_substr($rest, 1);
            }
        }

        return '(^| )('.implode('|', $forms).')';
    }

    /** Outstanding balance per row (one index probe per student on invoices_student_fk_idx). */
    public static function withDues(Builder|QueryBuilder $q): void
    {
        $q->addSelect(['dues' => function (Base $i): void {
            $i->selectRaw('coalesce(sum(i.balance), 0)')->from('invoices as i')
                ->whereColumn('i.student_id', 'students.id')->whereColumn('i.company_id', 'students.company_id')
                ->whereIn('i.status', ['issued', 'partial']);
        }]);
    }

    private static function date(mixed $v): ?string
    {
        return is_string($v) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $v) === 1 ? $v : null;
    }
}
