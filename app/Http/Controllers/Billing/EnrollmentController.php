<?php

namespace App\Http\Controllers\Billing;

use App\Enums\InvoiceStatus;
use App\Enums\PaymentMethod;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Billing\EnrollmentRequest;
use App\Models\Academic\Course;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Academic\Room;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Fee\DiscountScheme;
use App\Models\Lookup\Lookup;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\Money;
use App\Services\Billing\PaymentFiles;
use App\Services\Billing\PaymentService;
use App\Services\Catalog\RoomRules;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Enrollment\TeacherLinks;
use App\Services\Pdf\PdfFactory;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;
use Spatie\QueryBuilder\AllowedFilter;
use Spatie\QueryBuilder\QueryBuilder;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

/**
 * Enrolment wizard (program -> pace -> start/seat -> discounts -> preview -> pay -> confirm), enrolment list and the
 * schedule view (amortization-style table, shift schedule, print).
 */
class EnrollmentController extends BillingController
{
    public function index(Request $request): Response
    {
        $user = $request->user();
        $scheduleOnly = ! $user->can('enrollments.view');
        $money = $user->can('invoices.view');

        $rows = QueryBuilder::for(Enrollment::query()->with(['student:id,admission_no,first_name,last_name', 'program:id,code,name', 'pacePlan:id,code,name', 'teacher:id,name', 'branch:id,code'])->withExists('discounts'))
            ->when($scheduleOnly, fn ($q) => $q->whereIn('id', TeacherLinks::enrollmentIds((int) $user->id)))
            ->allowedFilters([
                AllowedFilter::callback('q', fn ($q, $v) => $q->whereIn('student_id', Student::query()->select('id')->search((string) $v))),
                AllowedFilter::callback('status', fn ($q, $v) => $q->whereIn('status', array_intersect(self::many($v), ['active', 'completed', 'dropped', 'frozen', 'transferred', 'inactive']))),
                AllowedFilter::callback('program', fn ($q, $v) => $q->whereIn('program_id', self::uuids($v))),
                AllowedFilter::callback('pace', fn ($q, $v) => $q->whereIn('pace_plan_id', self::uuids($v))),
                AllowedFilter::callback('branch', fn ($q, $v) => $q->whereIn('branch_id', self::uuids($v))),
                AllowedFilter::callback('teacher', fn ($q, $v) => $q->whereIn('id', TeacherLinks::enrollmentIds((int) User::query()
                    ->where('uuid', self::uuids($v)[0] ?? '00000000-0000-0000-0000-000000000000')->value('id')))),
                AllowedFilter::callback('discount', fn ($q, $v) => match ((string) $v) {
                    'any' => $q->has('discounts'),
                    'manual' => $q->whereHas('discounts', fn ($d) => $d->whereNull('discount_scheme_id')),
                    'none' => $q->doesntHave('discounts'),
                    default => $q,
                }),
                AllowedFilter::callback('dues', fn ($q, $v) => $money && filter_var($v, FILTER_VALIDATE_BOOLEAN)
                    ? $q->whereIn('id', Invoice::query()->select('enrollment_id')->whereIn('status', ['issued', 'partial'])->where('balance', '>', 0)) : $q),
                self::dateFilter('enrolled_from', 'enrolled_on', '>='),
                self::dateFilter('enrolled_to', 'enrolled_on', '<='),
                self::dateFilter('joining_from', 'joining_date', '>='),
                self::dateFilter('joining_to', 'joining_date', '<='),
            ])
            ->allowedSorts(['enrolled_on', 'joining_date'])
            ->defaultSort('-enrolled_on')
            ->paginate($this->perPage($request))->withQueryString();

        return Inertia::render('Billing/Enrollments/Index', [
            'enrollments' => $this->page($rows, fn (Enrollment $e) => [
                'id' => $e->id, 'student' => self::student($e->student), 'program' => $e->program->name, 'program_code' => $e->program->code,
                'pace' => $e->pacePlan->name, 'enrolled_on' => $e->enrolled_on->toDateString(), 'joining_date' => $e->joining_date->toDateString(),
                'status' => $e->status->value, 'price_locked' => $e->priceLocked(), 'teacher' => $e->teacher?->name, 'branch' => $e->branch?->code, 'discounted' => (bool) $e->discounts_exists,
            ]),
            'programs' => $this->programOptions(),
            'paces' => PacePlan::query()->orderBy('name')->get(['id', 'name'])->map(fn ($p) => ['value' => $p->id, 'label' => $p->name]),
            'teachers' => $scheduleOnly ? [] : array_map(fn ($t) => ['value' => $t['id'], 'label' => $t['name']], $this->teachers($this->tenant()->branchId())),
            'branches' => $this->branchOptions(),
            'can' => ['create' => $user->can('enrollments.create'), 'money' => $money],
        ]);
    }

    public function create(Request $request): Response
    {
        $branchId = $this->tenant()->branchId();
        $student = null;
        if ($request->filled('student') && Str::isUuid((string) $request->query('student'))) {
            $s = Student::query()->find($request->query('student'));
            $student = $s ? $this->studentCard($s) : null;
        }
        $today = CarbonImmutable::today()->toDateString();
        $settings = BillingSettings::for($this->tenant()->companyId(), $branchId);

        return Inertia::render('Billing/Enrollments/Create', [
            'student' => $student,
            'branch_ready' => $branchId !== null,
            'programs' => Program::query()->where('is_active', true)->withCount('programCourses')
                ->with(['electiveGroups.programCourses.course:id,name'])->orderBy('name')->get()
                ->map(fn (Program $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name, 'name_ur' => $p->name_ur, 'kind' => $p->kind->value,
                    'months' => $p->duration_months, 'courses' => $p->program_courses_count,
                    'electives' => $p->electiveGroups->map(fn ($g) => ['id' => $g->id, 'name' => $g->name, 'min' => $g->min_select, 'max' => $g->max_select,
                        'courses' => $g->programCourses->map(fn ($pc) => ['id' => $pc->course_id, 'name' => $pc->course->name])->values()->all()])->values()->all()]),
            'paces' => PacePlan::query()->active()->get()->map(fn (PacePlan $p) => ['id' => $p->id, 'code' => $p->code, 'name' => $p->name,
                'name_ur' => $p->name_ur, 'hours_per_day' => (string) $p->hours_per_day]),
            'teachers' => $this->teachers($branchId),
            'schemes' => DiscountScheme::query()->with('feeKinds')->availableOn($today)->whereNull('coupon_code')->orderBy('name')->get()
                ->map(fn (DiscountScheme $s) => ['id' => $s->id, 'name' => $s->name, 'type' => $s->type->value, 'value' => (string) $s->value,
                    'requires_approval' => (bool) $s->requires_approval, 'kinds' => $s->feeKinds->pluck('fee_kind')->map(fn ($k) => $k->value ?? $k)->all()]),
            'reasons' => Lookup::query()->where('type', 'concession_reason')->where('is_active', true)->orderBy('sort')->get(['id', 'label_en', 'label_ur'])
                ->map(fn ($l) => ['value' => $l->id, 'label' => ['en' => $l->label_en, 'ur' => $l->label_ur ?? $l->label_en]]),
            'methods' => collect(PaymentMethod::cases())->map(fn ($m) => ['value' => $m->value, 'label' => $m->label()]),
            'today' => $today,
            'manual_discount' => ['enabled' => $settings->manualDiscountEnabled(), 'max_percent' => $settings->manualDiscountMaxPercent()],
            // prefill from an approved online registration (or any link): coupon text and programme id, both re-checked on save
            'prefill' => [
                'coupon' => preg_match('/^[A-Za-z0-9-]{1,40}$/', (string) $request->query('coupon')) ? strtoupper((string) $request->query('coupon')) : null,
                'program' => Str::isUuid((string) $request->query('program')) ? (string) $request->query('program') : null,
                // from Overview > Timetable & capacity ("place a student here"): joining day + free seat, re-checked by the planner
                'joining' => preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('joining')) && (string) $request->query('joining') >= $today ? (string) $request->query('joining') : null,
                'room' => Str::isUuid((string) $request->query('room')) ? (string) $request->query('room') : null,
                'slot' => Str::isUuid((string) $request->query('slot')) ? (string) $request->query('slot') : null,
            ],
            'upload' => ['max_mb' => intdiv(PaymentFiles::MAX_KB, 1024)],
            'can' => ['approve_discount' => $request->user()->can('enrollments.approve_discount'), 'collect' => $request->user()->can('payments.collect')],
        ]);
    }

    /** JSON: quick student search for the wizard and the cashier screen. */
    public function students(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q', ''));
        if (mb_strlen($q) < 1) {
            return response()->json(['data' => []]);
        }
        $rows = Student::query()->search($q)->orderBy('first_name')->limit(12)->get(['id', 'admission_no', 'first_name', 'last_name', 'branch_id']);
        $phones = ContactPoint::query()->whereIn('student_id', $rows->pluck('id'))->where('kind', 'mobile')
            ->orderByDesc('is_primary')->get(['student_id', 'value'])->unique('student_id')->pluck('value', 'student_id');

        return response()->json(['data' => $rows->map(fn (Student $s) => self::student($s) + ['phone' => $phones[$s->id] ?? null])->all()]);
    }

    /**
     * JSON: free seats of every room and hour for the whole run of the chosen programme + pace from the joining date. A room that suits
     * none of the courses says why (`reason`); a room that suits only some lists the others (`elsewhere`: the planner finds them a room).
     */
    public function seats(Request $request, ScheduleGenerator $generator, CapacityService $capacity, RoomRules $rules): JsonResponse
    {
        $data = $request->validate(['program_id' => ['required', 'uuid'], 'pace_plan_id' => ['required', 'uuid'], 'joining_date' => ['required', 'date_format:Y-m-d'],
            'electives' => ['nullable', 'string', 'max:1200']]);
        $branchId = $this->branchId();
        $electives = self::uuids($data['electives'] ?? '');
        self::assertOffered($data['program_id'], $data['pace_plan_id']);
        $plan = $generator->preview($data + ['elective_course_ids' => $electives ?: null, 'charge_registration' => false, 'charge_closing' => false]);
        $pace = PacePlan::query()->findOrFail($data['pace_plan_id']);
        $first = $capacity->branchSlots($branchId)->first();
        $slotCount = $first ? $capacity->slotCountFor($pace, $first) : 1;

        $courses = Course::query()->whereIn('id', array_column($plan->items, 'course_id'))->get();
        $rooms = Room::query()->where('branch_id', $branchId)->get()->keyBy('id');
        $all = $rules->all();

        return response()->json([
            'from' => $plan->joiningDate, 'to' => $plan->endsOn(), 'slot_count' => $slotCount,
            'rooms' => array_map(function (array $row) use ($rooms, $courses, $rules, $all) {
                $refused = $courses->mapWithKeys(fn (Course $c) => [$c->name => $rules->refusal($c, $rooms[$row['room_id']], $all)])->filter();
                $none = $refused->count() === $courses->count();

                return $row + ['kind' => $rooms[$row['room_id']]->kind?->value, 'suitable' => ! $none, 'reason' => $none ? $refused->first()['reason'] : null,
                    'needs' => $none ? $courses->pluck('room_kind')->filter()->map(fn ($k) => $k->value)->unique()->values()->all() : [],
                    'elsewhere' => $none ? [] : $refused->keys()->all()];
            }, $capacity->seatMap($branchId, $plan->joiningDate, (string) $plan->endsOn(), $slotCount)),
        ]);
    }

    /** JSON: the full plan (nothing written). */
    public function preview(EnrollmentRequest $request, ScheduleGenerator $generator): JsonResponse
    {
        $this->branchId();
        self::assertOffered($request->validated('program_id'), $request->validated('pace_plan_id'));
        $input = $request->plan() + ['teacher_id' => $this->teacherId($request->validated('teacher_id'))];

        return response()->json(['plan' => $generator->preview($input)->toArray()]);
    }

    /** JSON: write the enrolment + schedule (+ optional first payment) atomically. */
    public function store(EnrollmentRequest $request, ScheduleGenerator $generator, PaymentService $payments): JsonResponse
    {
        $this->branchId();
        $student = Student::query()->findOrFail($request->validated('student_id'));
        self::assertOffered($request->validated('program_id'), $request->validated('pace_plan_id'));
        $input = $request->plan() + ['teacher_id' => $this->teacherId($request->validated('teacher_id'))];
        $pay = $request->validated('payment') ?? [];
        $amount = (float) ($pay['amount'] ?? 0);

        if ($amount > 0 && ! $request->user()->can('payments.collect')) {
            throw new RuleViolation('forbidden', __('You may enrol, but collecting fees needs the "Collect fees" permission.'));
        }

        [$enrollment, $payment] = DB::transaction(function () use ($generator, $payments, $student, $input, $pay, $amount, $request) {
            $enrollment = $generator->create($student, $input, $request->user());
            $payment = null;
            if ($amount > 0) {
                $invoiceIds = Invoice::query()->where('enrollment_id', $enrollment->id)->orderBy('due_date')->orderBy('issue_date')->pluck('id');
                $payment = $payments->collect($student, [
                    'amount' => $amount, 'method' => $pay['method'] ?? 'cash', 'reference' => $pay['reference'] ?? null,
                    'mode' => 'auto', 'include_scheduled' => true,
                    'invoice_ids' => ($pay['scope'] ?? 'first') === 'first' ? $invoiceIds->take(1)->all() : $invoiceIds->all(),
                ], $request->user());
            }

            return [$enrollment, $payment];
        });

        return response()->json([
            'enrollment_id' => $enrollment->id,
            'payment_id' => $payment?->id,
            'redirect' => route('enrollments.show', ['enrollment' => $enrollment->id, 'created' => 1]),
        ], 201);
    }

    public function show(Request $request, Enrollment $enrollment): Response
    {
        $user = $request->user();
        $this->assertScheduleAccess($request, $enrollment);
        $money = $user->can('invoices.view');

        $enrollment->load(['student:id,admission_no,first_name,last_name,branch_id', 'program:id,code,name,name_ur', 'pacePlan:id,code,name,name_ur,hours_per_day',
            'teacher:id,uuid,name', 'creator:id,name', 'discounts.scheme:id,name,code',
            'items' => fn ($q) => $q->with(['course:id,code,name,name_ur,credit_hours', 'room:id,name', 'teacher:id,name'])]);

        $moved = self::movedByCalendar($enrollment);
        $hours = app(ItemSlots::class);
        $coTeachers = EnrollmentItemTeacher::query()->whereIn('enrollment_item_id', $enrollment->items->pluck('id'))
            ->join('users', 'users.id', '=', 'enrollment_item_teachers.teacher_id')
            ->get(['enrollment_item_teachers.enrollment_item_id', 'enrollment_item_teachers.role', 'users.name'])->groupBy('enrollment_item_id');

        $invoices = $money ? Invoice::query()->where('enrollment_id', $enrollment->id)->with('lines:id,invoice_id,description,enrollment_item_id,sort')
            ->orderBy('due_date')->orderBy('issue_date')->get() : collect();

        $remaining = '0.00';
        foreach ($invoices as $i) {
            if ($i->status !== InvoiceStatus::Void) {
                $remaining = Money::add($remaining, (string) $i->balance);
            }
        }
        $rows = [];
        foreach ($invoices as $i) {
            if ($i->status !== InvoiceStatus::Void) {
                $remaining = Money::sub($remaining, (string) $i->balance);
            }
            $rows[] = ['id' => $i->id, 'number' => $i->number, 'status' => $i->status->value, 'issue_date' => $i->issue_date->toDateString(),
                'due_date' => $i->due_date->toDateString(), 'for' => $i->lines->pluck('description')->implode(', '),
                'amount' => Money::add((string) $i->subtotal, (string) $i->fine_total), 'discount' => (string) $i->discount_total,
                'total' => (string) $i->total, 'paid' => (string) $i->paid_amount, 'balance' => (string) $i->balance, 'remaining_after' => $remaining,
                'overdue' => in_array($i->status, [InvoiceStatus::Issued, InvoiceStatus::Partial], true) && $i->due_date->lt(CarbonImmutable::today())];
        }
        $live = $invoices->where('status', '!=', InvoiceStatus::Void);

        return Inertia::render('Billing/Enrollments/Show', [
            'enrollment' => [
                'id' => $enrollment->id, 'student' => $this->studentCard($enrollment->student), 'status' => $enrollment->status->value,
                'program' => ['name' => $enrollment->program->name, 'name_ur' => $enrollment->program->name_ur, 'code' => $enrollment->program->code],
                'pace' => ['name' => $enrollment->pacePlan->name, 'name_ur' => $enrollment->pacePlan->name_ur, 'hours_per_day' => (string) $enrollment->pacePlan->hours_per_day],
                'enrolled_on' => $enrollment->enrolled_on->toDateString(), 'joining_date' => $enrollment->joining_date->toDateString(),
                'price_locked_as_of' => $enrollment->price_locked_as_of?->toDateString(), 'teacher' => $enrollment->teacher?->name,
                'created_by' => $enrollment->creator?->name,
                'discounts' => $enrollment->discounts->map(fn ($d) => ['name' => $d->scheme?->name, 'manual' => $d->isManual(), 'scope' => $d->manual_scope,
                    'type' => $d->type->value, 'value' => (string) $d->value, 'note' => $d->isManual() ? $d->note : null])->all(),
                'items' => $enrollment->items->map(fn (EnrollmentItem $i) => [
                    'id' => $i->id, 'sequence' => $i->sequence, 'course' => $i->course->name, 'course_ur' => $i->course->name_ur, 'code' => $i->course->code,
                    'starts_on' => $i->starts_on->toDateString(), 'ends_on' => $i->ends_on->toDateString(), 'status' => $i->status->value,
                    'room' => $i->room?->name, 'time' => $hours->label($enrollment->branch_id, $i), 'hours' => $i->slot_count,
                    'teacher' => $i->teacher?->name,
                    'co_teachers' => $coTeachers->get($i->id, collect())->map(fn ($t) => $t->name.($t->role ? ' ('.$t->role.')' : ''))->values()->all(),
                    'moved_reason' => ($m = $moved[$i->course->code] ?? null) !== null && $m['starts_on'] === $i->starts_on->toDateString() ? $m['reason'] : null,
                ])->all(),
            ],
            'invoices' => $rows,
            'totals' => $money ? [
                'amount' => number_format($live->sum(fn ($i) => (float) $i->subtotal + (float) $i->fine_total), 2, '.', ''),
                'discount' => number_format($live->sum(fn ($i) => (float) $i->discount_total), 2, '.', ''),
                'paid' => number_format($live->sum(fn ($i) => (float) $i->paid_amount), 2, '.', ''),
                'balance' => number_format($live->sum(fn ($i) => (float) $i->balance), 2, '.', ''),
                'overdue' => number_format($live->filter(fn ($i) => in_array($i->status, [InvoiceStatus::Issued, InvoiceStatus::Partial], true) && $i->due_date->lt(CarbonImmutable::today()))->sum(fn ($i) => (float) $i->balance), 2, '.', ''),
            ] : null,
            'created' => (bool) $request->query('created'),
            'last_payment' => $request->query('created') && $money
                ? Payment::query()->where('student_id', $enrollment->student_id)->where('created_at', '>=', now()->subMinutes(10))->latest('created_at')->value('id')
                : null,
            'can' => [
                'shift' => $user->can('schedule.shift') && $enrollment->status->value === 'active',
                'money' => $money,
                'collect' => $user->can('payments.collect'),
                'statement' => $user->can('invoices.view') || $user->can('payments.view'),
            ],
        ]);
    }

    public function shift(Request $request, Enrollment $enrollment, ScheduleRebuilder $rebuilder): RedirectResponse
    {
        $data = $request->validate(['from' => ['required', 'date_format:Y-m-d', 'after_or_equal:'.now()->subDays(7)->toDateString()], 'reason' => ['required', 'string', 'min:3', 'max:255']]);
        $n = $rebuilder->shiftFrom($enrollment, CarbonImmutable::parse($data['from']), $data['reason'], manual: true);

        return back()->with('success', trans_choice(':n course moved.|:n courses moved.', $n, ['n' => $n]));
    }

    public function schedulePdf(Request $request, Enrollment $enrollment, BillingDocuments $docs): HttpResponse
    {
        $this->assertScheduleAccess($request, $enrollment);
        $enrollment->load('student:id,admission_no,first_name,last_name,branch_id');

        return PdfFactory::inline($docs->schedule($enrollment, $request->boolean('bw')), 'schedule-'.$enrollment->student->admission_no.'.pdf');
    }

    /**
     * Course code => last automatic (calendar) move of its run: the schedule shows "moved due to holiday: <name>" while the run
     * still has the dates of that move.
     *
     * @return array<string, array{reason: string, starts_on: string}>
     */
    private static function movedByCalendar(Enrollment $enrollment): array
    {
        $rows = DB::table('activity_log')->where('subject_type', $enrollment->getMorphClass())->where('subject_id', $enrollment->id)
            ->where('event', 'schedule.calendar_shift')->orderBy('id')->limit(50)->pluck('properties');
        $out = [];
        foreach ($rows as $json) {
            $p = json_decode((string) $json, true) ?: [];
            foreach ($p['runs'] ?? [] as $run) {
                $out[$run[0]] = ['reason' => (string) ($p['reason'] ?? ''), 'starts_on' => (string) $run[1]];
            }
        }

        return $out;
    }

    /** A teacher (schedule.view only) sees only enrolments they teach. */
    private function assertScheduleAccess(Request $request, Enrollment $enrollment): void
    {
        $user = $request->user();
        if ($user->can('enrollments.view')) {
            return;
        }
        $teaches = $enrollment->teacher_id === $user->id
            || EnrollmentItem::query()->where('enrollment_id', $enrollment->id)->whereIn('id', TeacherLinks::itemIds((int) $user->id))->exists();
        abort_unless($teaches, 403);
    }

    /** @return array<string, mixed> */
    private function studentCard(Student $s): array
    {
        return self::student($s) + [
            'phone' => ContactPoint::query()->where('student_id', $s->id)->where('kind', 'mobile')->orderByDesc('is_primary')->value('value'),
        ];
    }

    /** New enrolments only take active programmes and pace plans (transfers of running enrolments may keep a deactivated one). */
    private static function assertOffered(string $programId, string $paceId): void
    {
        if (! Program::query()->whereKey($programId)->where('is_active', true)->exists()) {
            throw new RuleViolation('program_inactive', __('This programme is deactivated: it is not offered for new enrolments.'));
        }
        if (! PacePlan::query()->whereKey($paceId)->where('is_active', true)->exists()) {
            throw new RuleViolation('pace_inactive', __('This pace plan is deactivated: it is not offered for new enrolments.'));
        }
    }
}
