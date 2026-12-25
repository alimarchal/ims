<?php

namespace App\Http\Controllers\Dashboard;

use App\Http\Controllers\Controller;
use App\Models\User;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Backend of the Ctrl+K palette: `GET /search?q=` -> `{q, groups: [{key, label: {en, ur}, items: [{id, title, subtitle, href}]}]}`.
 *
 * - a group is only searched when the user holds its permission (config modules.dashboard.search.groups, ANY of the listed ones);
 * - every query is tenant scoped with forCompany()/forBranch() (a branch user never gets another branch's rows);
 * - at most `limit` (8) items per group, prefix / trigram index friendly predicates, throttled per user in the route;
 * - students: name (pg_trgm), admission number (prefix), CNIC (prefix) and phone digits (pg_trgm on contact_points.value).
 */
class GlobalSearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $q = trim(preg_replace('/\s+/u', ' ', (string) $request->query('q', '')) ?? '');
        $q = mb_substr($q, 0, 60);
        $min = (int) config('modules.dashboard.search.min_length', 2);

        if (mb_strlen($q) < $min) {
            return response()->json(['q' => $q, 'groups' => []]);
        }

        $user = $request->user();
        $limit = (int) config('modules.dashboard.search.limit', 8);
        $groups = [];

        foreach ([
            'students' => [['en' => 'Students', 'ur' => 'طلبہ'], fn () => $this->students($q, $limit)],
            'invoices' => [['en' => 'Invoices', 'ur' => 'انوائسز'], fn () => $this->invoices($q, $limit)],
            'receipts' => [['en' => 'Receipts', 'ur' => 'رسیدیں'], fn () => $this->receipts($q, $limit)],
            'certificates' => [['en' => 'Certificates', 'ur' => 'سرٹیفکیٹس'], fn () => $this->certificates($q, $limit)],
        ] as $key => [$label, $run]) {
            if (! $this->allowed($user, $key)) {
                continue;
            }
            $items = $run();
            if ($items !== []) {
                $groups[] = ['key' => $key, 'label' => $label, 'items' => $items];
            }
        }

        return response()->json(['q' => $q, 'groups' => $groups])->header('Cache-Control', 'no-store');
    }

    private function allowed(User $user, string $group): bool
    {
        foreach ((array) config("modules.dashboard.search.groups.$group", []) as $permission) {
            if ($user->can($permission)) {
                return true;
            }
        }

        return false;
    }

    private function url(string $route, string $fallback, string $id): string
    {
        return Route::has($route) ? route($route, $id, false) : str_replace('{id}', $id, $fallback);
    }

    /** @return list<array<string, string|null>> */
    private function students(string $q, int $limit): array
    {
        $like = ReportContext::like($q);
        $prefix = ReportContext::like($q, true);
        $digits = preg_replace('/\D+/', '', $q) ?? '';
        $numeric = $digits !== '' && preg_match('/^[\d\s+()\-]+$/', $q) === 1;

        $base = DB::table('students as s')->forCompany()->forBranch()->join('student_statuses as st', 'st.id', '=', 's.status_id')->join('branches as b', 'b.id', '=', 's.branch_id')
            ->whereNull('s.deleted_at');

        if ($numeric) {
            // national number without 0 / 92 prefix, matched inside the stored E.164 value (trigram index)
            $national = preg_replace('/^(?:92|0)+/', '', $digits) ?? $digits;
            $phone = strlen($national) >= 3 ? $national : null;
            $base->where(function ($w) use ($digits, $phone, $prefix) {
                $w->whereRaw('lower(s.admission_no) like ?', [$prefix])->orWhere('s.cnic', 'like', $digits.'%');
                if ($phone !== null) {
                    $w->orWhereExists(fn ($e) => $e->selectRaw('1')->from('contact_points as cp')->whereColumn('cp.student_id', 's.id')->whereColumn('cp.company_id', 's.company_id')
                        ->whereNotNull('cp.student_id')->where('cp.value', 'like', '%'.$phone.'%'));
                }
            });
        } else {
            $base->where(fn ($w) => $w->whereRaw("lower(s.first_name || ' ' || coalesce(s.last_name, '')) like ?", [$like])->orWhereRaw('lower(s.admission_no) like ?', [$prefix]));
        }

        return $base->selectRaw("s.id, s.first_name || ' ' || coalesce(s.last_name, '') as name, s.admission_no, b.code as branch, st.label_en as status")
            ->orderBy('s.first_name')->orderBy('s.id')->limit($limit)->get()
            ->map(fn ($r) => ['id' => $r->id, 'title' => trim($r->name), 'subtitle' => $r->admission_no.' · '.$r->branch.' · '.$r->status, 'href' => $this->url('students.show', '/students/{id}', $r->id)])->all();
    }

    /** @return list<array<string, string|null>> */
    private function invoices(string $q, int $limit): array
    {
        return DB::table('invoices as i')->forCompany()->forBranch()->join('students as st', 'st.id', '=', 'i.student_id')
            ->whereNotNull('i.number')->whereRaw('lower(i.number) like ?', [ReportContext::like($q, true)])
            ->selectRaw("i.id, i.number, i.status, i.total, case when i.status = 'void' then 0 else i.balance end as balance, st.first_name || ' ' || coalesce(st.last_name, '') as student")
            ->orderBy('i.number')->limit($limit)->get()
            ->map(fn ($r) => ['id' => $r->id, 'title' => $r->number, 'subtitle' => trim($r->student).' · '.$r->status.' · Rs '.number_format((float) $r->balance).' / '.number_format((float) $r->total),
                'href' => $this->url('invoices.show', '/invoices/{id}', $r->id)])->all();
    }

    /** @return list<array<string, string|null>> */
    private function receipts(string $q, int $limit): array
    {
        return DB::table('payments as p')->forCompany()->forBranch()->join('students as st', 'st.id', '=', 'p.student_id')
            ->whereRaw('lower(p.number) like ?', [ReportContext::like($q, true)])
            ->selectRaw("p.id, p.number, p.status, p.amount, p.received_on, st.first_name || ' ' || coalesce(st.last_name, '') as student")
            ->orderBy('p.number')->limit($limit)->get()
            ->map(fn ($r) => ['id' => $r->id, 'title' => $r->number, 'subtitle' => trim($r->student).' · Rs '.number_format((float) $r->amount).' · '.$r->received_on.($r->status === 'void' ? ' · void' : ''),
                'href' => $this->url('payments.show', '/payments/{id}', $r->id)])->all();
    }

    /** @return list<array<string, string|null>> */
    private function certificates(string $q, int $limit): array
    {
        return DB::table('certificate_issues as ci')->forCompany()->forBranch()->join('enrollments as e', 'e.id', '=', 'ci.enrollment_id')->join('students as st', 'st.id', '=', 'e.student_id')
            ->whereRaw('ci.serial '.Sql::ilike().' ?', [ReportContext::like($q)])
            ->selectRaw("ci.id, ci.serial, ci.issued_on, ci.revoked_at, st.first_name || ' ' || coalesce(st.last_name, '') as student")
            ->orderBy('ci.serial')->limit($limit)->get()
            ->map(fn ($r) => ['id' => $r->id, 'title' => $r->serial, 'subtitle' => trim($r->student).' · '.$r->issued_on.($r->revoked_at ? ' · revoked' : ''),
                'href' => $this->url('certificates.show', '/certificates/{id}', $r->id)])->all();
    }
}
