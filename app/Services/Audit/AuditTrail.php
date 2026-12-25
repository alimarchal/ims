<?php

namespace App\Services\Audit;

use App\Models\Branch;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Reads the audit log of the current institute: which entries a user may see, the filters of the screen (also used by print and CSV)
 * and the figures on top. A user without branches.view_all sees company-level entries and those of their own branches.
 */
class AuditTrail
{
    public const FILTERS = ['q', 'from', 'to', 'user', 'area', 'action', 'type', 'branch', 'ip', 'sensitive'];

    /** Records whose name can be searched: table => name expression. */
    private const NAMED = [
        'students' => "concat_ws(' ', first_name, last_name, admission_no)", 'users' => "concat_ws(' ', name, email)", 'fee_types' => 'name', 'programs' => 'name',
        'courses' => 'name', 'discount_schemes' => 'name', 'invoices' => 'number', 'payments' => 'number', 'rooms' => 'name', 'branches' => 'name',
    ];

    public function __construct(private readonly CurrentTenant $tenant) {}

    /** Entries the user may see, unfiltered (alias a; u = who did it; b = branch). */
    public function visible(User $user): Builder
    {
        // causer_id is text: the side that is converted leaves an index usable on each database
        $causer = Sql::isMySql() ? ['u.id', '=', DB::raw(Sql::int('a.causer_id'))] : [DB::raw(Sql::text('u.id')), '=', 'a.causer_id'];

        return DB::table('activity_log as a')->forCompany()
            ->leftJoin('users as u', fn ($j) => $j->on(...$causer)->where('a.causer_type', $user->getMorphClass()))
            ->leftJoin('branches as b', 'b.id', '=', 'a.branch_id')
            ->when(! $user->can('branches.view_all'), fn ($q) => $q->where(
                fn ($w) => $w->whereNull('a.branch_id')->orWhereIn('a.branch_id', $this->tenant->accessibleBranchIds($user))
                // an entry about a branch itself carries no branch_id when the head office wrote it
            )->where(fn ($w) => $w->whereNull('a.subject_type')->orWhere('a.subject_type', '<>', (new Branch)->getMorphClass())
                ->orWhereIn('a.subject_id', array_map('strval', $this->tenant->accessibleBranchIds($user)))));
    }

    /** @param array<string, string> $f filter map (self::FILTERS) */
    public function filtered(User $user, array $f): Builder
    {
        $q = $this->visible($user);
        [$from, $to] = [$this->day($f['from'] ?? ''), $this->day($f['to'] ?? '')];

        $q->when($from, fn ($w) => $w->where('a.created_at', '>=', $from))
            ->when($to, fn ($w) => $w->where('a.created_at', '<', $to->copy()->addDay()))
            ->when($f['user'] ?? null, fn ($w, $id) => $id === 'system'
                ? $w->whereNull('a.causer_id')
                : $w->whereIn('a.causer_id', DB::table('users')->selectRaw(Sql::text('id'))->whereRaw(Sql::text('uuid').' = ?', [$id])))
            ->when($f['type'] ?? null, fn ($w, $type) => $w->where('a.subject_type', 'like', '%'.$this->escape('\\'.$type)))
            ->when($f['branch'] ?? null, fn ($w, $id) => Str::isUuid($id) ? $w->where('a.branch_id', $id) : $w->whereRaw('1 = 0'))
            ->when($f['ip'] ?? null, fn ($w, $ip) => $w->where('a.ip_address', 'like', $this->escape($ip).'%'));

        if (array_filter([$f['area'] ?? '', $f['action'] ?? '', $f['sensitive'] ?? ''])) {
            $q->whereIn('a.event', $this->events(fn (string $e) => (empty($f['area']) || in_array(AuditVocabulary::area($e), explode(',', $f['area']), true))
                && (empty($f['action']) || in_array(AuditVocabulary::verb($e)[0], explode(',', $f['action']), true))
                && (empty($f['sensitive']) || AuditVocabulary::verb($e)[3])));
        }

        if (($term = trim($f['q'] ?? '')) !== '') {
            $like = '%'.$this->escape($term).'%';
            $code = '%'.$this->escape(str_replace(' ', '_', $term)).'%';
            $ilike = Sql::ilike();
            $properties = Sql::pick('a.properties::text', 'CAST(a.properties AS char) COLLATE utf8mb4_unicode_ci');
            $q->where(function ($w) use ($like, $code, $term, $ilike, $properties) {
                $w->where('a.description', $ilike, $like)->orWhere('a.event', $ilike, $code)->orWhere('u.name', $ilike, $like)
                    ->orWhere('a.subject_id', $term)->orWhereRaw("{$properties} {$ilike} ?", [$like]);
                if (Sql::isMySql()) {
                    // MariaDB keeps json as it was written: Urdu letters as \u0627 and / as \/
                    $w->orWhereRaw("{$properties} like ?", ['%'.$this->escape(substr(json_encode($term, JSON_INVALID_UTF8_SUBSTITUTE), 1, -1)).'%']);
                }
                foreach (self::NAMED as $table => $expr) {
                    $w->orWhere(fn ($s) => $s->where('a.subject_type', 'like', '%'.$this->escape('\\'.Str::studly(Str::singular($table))))
                        ->whereIn('a.subject_id', DB::table($table)->forCompany()->selectRaw(Sql::text('id'))->whereRaw("{$expr} {$ilike} ?", [$like])));
                }
            });
        }

        return $q;
    }

    /** Columns the presenter needs, newest first. */
    public function select(Builder $q): Builder
    {
        return $q->orderByDesc('a.id')->select(['a.id', 'a.event', 'a.description', 'a.subject_type', 'a.subject_id', 'a.properties', 'a.ip_address', 'a.created_at',
            'a.causer_id', 'u.name as causer_name', 'b.name as branch_name']);
    }

    /** @return array{today: int, users: int, sensitive: int, signins: int} */
    public function tiles(User $user): array
    {
        $today = Carbon::now($this->timezone())->startOfDay()->setTimezone(config('app.timezone'));
        $day = $this->visible($user)->where('a.created_at', '>=', $today)
            ->selectRaw("count(*) AS n, count(DISTINCT a.causer_id) AS users, count(CASE WHEN a.event = 'auth.login' THEN 1 END) AS signins")->first();

        return [
            'today' => (int) $day->n,
            'users' => (int) $day->users,
            'signins' => (int) $day->signins,
            'sensitive' => $this->visible($user)->where('a.created_at', '>=', $today->copy()->subDays(6))
                ->whereIn('a.event', $this->events(fn (string $e) => AuditVocabulary::verb($e)[3]))->count(),
        ];
    }

    /** Choices of the filter panel. */
    public function options(User $user): array
    {
        $all = $user->can('branches.view_all');
        $branchIds = $this->tenant->accessibleBranchIds($user);
        $pairs = fn (array $map, int $at) => collect($map)->map(fn (array $v, string $k) => ['value' => $k, 'en' => $v[$at], 'ur' => $v[$at + 1]])->values()->all();

        return [
            'users' => User::query()->where('company_id', $this->tenant->companyId())
                ->when(! $all, fn ($q) => $q->where(fn ($w) => $w->whereKey($user->id)->orWhereHas('branches', fn ($b) => $b->whereIn('branches.id', $branchIds))))
                ->orderBy('name')->limit(1000)->get(['id', 'uuid', 'name'])->map(fn (User $u) => ['value' => (string) $u->uuid, 'label' => $u->name])->all(),
            'branches' => Branch::query()->whereIn('id', $branchIds)->orderBy('name')->get(['id', 'name'])->map(fn (Branch $b) => ['value' => $b->id, 'label' => $b->name])->all(),
            'areas' => $pairs(AuditVocabulary::AREAS, 0),
            'actions' => $pairs(AuditVocabulary::ACTIONS, 1),
            'types' => $this->visible($user)->whereNotNull('a.subject_type')->distinct()->pluck('a.subject_type')
                ->map(fn (string $c) => ['value' => class_basename($c)] + AuditVocabulary::type($c))->sortBy('en')->values()->all(),
        ];
    }

    public function timezone(): string
    {
        $tz = (string) Setting::lookup('locale.timezone', 'Asia/Karachi', $this->tenant->companyId());

        return in_array($tz, timezone_identifiers_list(), true) ? $tz : 'Asia/Karachi';
    }

    /** Event codes present in the log that pass $test (a few hundred at most). @return list<string> */
    private function events(callable $test): array
    {
        return DB::table('activity_log')->forCompany()->whereNotNull('event')->distinct()->pluck('event')->filter($test)->values()->all();
    }

    /** Start of a calendar day of the institute, in the zone the database is written in; NULL for anything that is not a date. */
    private function day(string $date): ?Carbon
    {
        if (! preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', $date, $m) || ! checkdate((int) $m[2], (int) $m[3], (int) $m[1])) {
            return null;
        }

        return Carbon::parse($date, $this->timezone())->startOfDay()->setTimezone(config('app.timezone'));
    }

    private function escape(string $like): string
    {
        return addcslashes($like, '\\%_');
    }
}
