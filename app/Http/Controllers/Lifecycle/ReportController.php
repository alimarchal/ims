<?php

namespace App\Http\Controllers\Lifecycle;

use App\Http\Controllers\Controller;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/**
 * "Active, left and returned": students by status, enrolments by status, what changed in the period (left, frozen, re-joined,
 * re-admitted, completed, dropped) and the follow-up list (inactive / frozen enrolments, oldest first). Current branch, or
 * every branch the user may see when no branch is selected.
 */
class ReportController extends Controller
{
    public function index(Request $request, CurrentTenant $tenant): Response
    {
        $data = $request->validate(['from' => ['nullable', 'date_format:Y-m-d'], 'to' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:from']]);
        $today = CarbonImmutable::today();
        $from = $data['from'] ?? $today->startOfMonth()->toDateString();
        $to = $data['to'] ?? $today->toDateString();
        $company = (string) $tenant->companyId();
        $branches = $tenant->branchId() !== null ? [$tenant->branchId()] : $tenant->accessibleBranchIds();

        $students = DB::table('students as s')->join('student_statuses as st', 'st.id', '=', 's.status_id')
            ->where('s.company_id', $company)->whereIn('s.branch_id', $branches)->whereNull('s.deleted_at')
            ->groupBy('st.code', 'st.label_en', 'st.label_ur', 'st.sort')->orderBy('st.sort')
            ->get(['st.code', 'st.label_en', 'st.label_ur', DB::raw('count(*) as n')])
            ->map(fn ($r) => ['code' => $r->code, 'en' => $r->label_en, 'ur' => $r->label_ur ?: $r->label_en, 'n' => (int) $r->n])->all();

        $enrolments = DB::table('enrollments')->where('company_id', $company)->whereIn('branch_id', $branches)
            ->groupBy('status')->selectRaw('status, count(*) as n')->pluck('n', 'status')->map(fn ($n) => (int) $n)->all();

        // each change is logged twice (enrolment row + mirrored student row): enrolment moves are counted on the
        // enrolment rows, admissions / re-admissions / graduations on the student rows
        $counted = function ($q, string $prefix = '') {
            $q->where(fn ($w) => $w->whereNotNull($prefix.'enrollment_id')->whereIn($prefix.'event', ['frozen', 'inactive', 'rejoined', 'dropped', 'completed', 'transferred']))
                ->orWhere(fn ($w) => $w->whereNull($prefix.'enrollment_id')->whereIn($prefix.'event', ['admitted', 'readmitted', 'graduated']));
        };
        $moves = DB::table('lifecycle_events')->where('company_id', $company)->whereIn('branch_id', $branches)
            ->whereBetween('effective_on', [$from, $to])->where(fn ($q) => $counted($q))->groupBy('event')->selectRaw('event, count(*) as n')->pluck('n', 'event')->map(fn ($n) => (int) $n)->all();

        $recent = DB::table('lifecycle_events as l')->join('students as s', 's.id', '=', 'l.student_id')
            ->leftJoin('enrollments as e', 'e.id', '=', 'l.enrollment_id')->leftJoin('programs as p', 'p.id', '=', 'e.program_id')
            ->leftJoin('users as u', 'u.id', '=', 'l.created_by')
            ->where('l.company_id', $company)->whereIn('l.branch_id', $branches)->whereBetween('l.effective_on', [$from, $to])
            ->where(fn ($q) => $counted($q, 'l.'))->where('l.event', '<>', 'admitted')
            ->orderByDesc('l.effective_on')->orderByDesc('l.created_at')->limit(100)
            ->get(['l.event', 'l.effective_on', 'l.reason', 's.id as student_id', 's.first_name', 's.last_name', 's.admission_no', 'p.name as program', 'u.name as by'])
            ->map(fn ($r) => ['event' => $r->event, 'date' => $r->effective_on, 'reason' => $r->reason, 'student_id' => $r->student_id,
                'student' => trim($r->first_name.' '.($r->last_name ?? '')), 'admission_no' => $r->admission_no, 'program' => $r->program, 'by' => $r->by])->all();

        $followUp = DB::table('enrollments as e')->join('students as s', 's.id', '=', 'e.student_id')->join('programs as p', 'p.id', '=', 'e.program_id')
            ->where('e.company_id', $company)->whereIn('e.branch_id', $branches)->whereIn('e.status', ['inactive', 'frozen'])->whereNull('s.deleted_at')
            ->orderByRaw('coalesce(e.expected_return_on, CAST(e.status_changed_at AS date), CAST(e.updated_at AS date))')->limit(100)
            ->get(['e.id', 'e.status', 'e.expected_return_on', 'e.status_changed_at', 'e.updated_at', 's.id as student_id', 's.first_name', 's.last_name', 's.admission_no', 'p.name as program'])
            ->map(fn ($r) => ['enrollment_id' => $r->id, 'status' => $r->status, 'since' => substr((string) ($r->status_changed_at ?? $r->updated_at), 0, 10),
                'return_on' => $r->expected_return_on, 'student_id' => $r->student_id, 'student' => trim($r->first_name.' '.($r->last_name ?? '')),
                'admission_no' => $r->admission_no, 'program' => $r->program])->all();

        return Inertia::render('Lifecycle/Report', [
            'filters' => ['from' => $from, 'to' => $to],
            'students' => $students,
            'enrolments' => $enrolments,
            'moves' => $moves,
            'recent' => $recent,
            'follow_up' => $followUp,
        ]);
    }
}
