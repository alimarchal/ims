<?php

namespace App\Http\Controllers\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Billing\Invoice;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Services\Billing\BillingSettings;
use App\Services\Messaging\Messenger;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/** Overdue / defaulters list (one row per student: overdue amount, oldest due date, days late) with "send reminder". */
class DefaulterController extends BillingController
{
    public function index(Request $request): Response
    {
        $today = CarbonImmutable::today()->toDateString();
        $minDays = max(0, (int) $request->input('filter.min_days', 0));
        $q = trim((string) $request->input('filter.q', ''));

        $branches = array_values(array_filter(explode(',', (string) $request->input('filter.branch', '')), fn ($id) => Str::isUuid($id)));

        $overdue = Invoice::query()->overdue($today)
            ->when($branches !== [], fn ($w) => $w->whereIn('branch_id', $branches))
            ->when($minDays > 0, fn ($w) => $w->where('due_date', '<=', CarbonImmutable::today()->subDays($minDays)->toDateString()))
            ->when($q !== '', fn ($w) => $w->whereIn('student_id', Student::query()->select('id')->search($q)));
        $totals = (clone $overdue)->selectRaw('count(DISTINCT student_id) AS students, COALESCE(sum(balance), 0) AS amount')->first();
        $agg = $overdue->groupBy('student_id')
            ->select('student_id', DB::raw('count(*) AS invoices'), DB::raw('sum(balance) AS overdue'), DB::raw('min(due_date) AS oldest_due'))
            ->orderByDesc(DB::raw('sum(balance)'));

        $page = $agg->paginate($this->perPage($request))->withQueryString();
        $ids = collect($page->items())->pluck('student_id');
        $students = Student::query()->whereIn('id', $ids)->get(['id', 'admission_no', 'first_name', 'last_name'])->keyBy('id');
        $phones = ContactPoint::query()->whereIn('student_id', $ids)->where('kind', 'mobile')->orderByDesc('is_primary')
            ->get(['student_id', 'value'])->unique('student_id')->pluck('value', 'student_id');

        return Inertia::render('Billing/Defaulters', [
            'rows' => $this->page($page, fn ($r) => [
                'student' => isset($students[$r->student_id]) ? self::student($students[$r->student_id]) : ['id' => $r->student_id, 'name' => '-', 'admission_no' => ''],
                'phone' => $phones[$r->student_id] ?? null, 'invoices' => (int) $r->invoices, 'overdue' => number_format((float) $r->overdue, 2, '.', ''),
                'oldest_due' => (string) $r->oldest_due, 'days' => CarbonImmutable::parse($r->oldest_due)->diffInDays(CarbonImmutable::today()),
            ]),
            'totals' => ['students' => (int) $totals->students, 'amount' => number_format((float) $totals->amount, 2, '.', '')],
            'filters' => ['q' => $q, 'min_days' => $minDays ?: null],
            'branches' => $this->branchOptions(),
            'can' => ['remind' => class_exists(Messenger::class) && $request->user()->can('invoices.view'), 'collect' => $request->user()->can('payments.collect')],
        ]);
    }

    public function remind(Student $student): RedirectResponse
    {
        if (! class_exists(Messenger::class)) {
            throw new RuleViolation('messaging_missing', __('Messaging is not installed: reminders cannot be sent.'));
        }
        $today = CarbonImmutable::today()->toDateString();
        $overdue = Invoice::query()->where('student_id', $student->id)->overdue($today);
        $amount = (string) (clone $overdue)->sum('balance');
        if ((float) $amount <= 0) {
            throw new RuleViolation('nothing_overdue', __('This student has nothing overdue.'));
        }
        $oldest = (clone $overdue)->min('due_date');
        $template = BillingSettings::for($student->company_id, $student->branch_id)->reminderTemplate();

        $queued = app(Messenger::class)->queue($template, $student, [
            'student_name' => $student->full_name, 'admission_no' => $student->admission_no,
            'amount' => number_format((float) $amount, 0), 'due_date' => CarbonImmutable::parse($oldest)->format('d-M-Y'),
        ]);

        return back()->with('success', $queued === [] ? __('No channel is allowed for this student (no opt-in): nothing was sent.') : __('Reminder queued.'));
    }
}
