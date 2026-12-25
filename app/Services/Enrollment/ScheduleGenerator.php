<?php

namespace App\Services\Enrollment;

use App\Enums\BillingMode;
use App\Enums\DiscountType;
use App\Enums\EnrollmentItemStatus;
use App\Enums\EnrollmentStatus;
use App\Enums\FeeKind;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Course;
use App\Models\Academic\CourseTeacher;
use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\EnrollmentItemTeacher;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Academic\ProgramElectiveGroup;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Models\Billing\Invoice;
use App\Models\Billing\InvoiceLine;
use App\Models\Fee\DiscountScheme;
use App\Models\Fee\EnrollmentDiscount;
use App\Models\Fee\FeeType;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Billing\BillingSettings;
use App\Services\Billing\DbRules;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\Money;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Catalog\RoomRules;
use App\Services\Fees\FeeRateResolver;
use App\Services\Promotions\CouponGuard;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;

/**
 * Builds an enrolment's whole plan from program + pace + joining date + seat (room, first slot) + teacher:
 *
 * COURSE RUNS (enrollment_items), one per program course in program order, back to back on WORKING days only (programme
 * course_mode 'sequential', the default; 'parallel' starts every course on the joining day and splits the daily slots between them)
 * (WorkingCalendar: weekly off days and closed holidays are skipped). A run lasts ceil(credit_hours / hours_per_day) working
 * days and books ceil(hours_per_day / slot length) slots per day. So the same rule gives Regular (1 h/day: one slot,
 * ~26 days per course), Fast Track (2 h/day: two slots, half the days) and Crash (4 h/day: four slots, a quarter) -
 * no special cases, any custom pace works.
 *
 * DAILY HOURS: `slot_ids` holds the hours the student chose (exactly as many as the pace needs, gaps allowed); without it the hours are
 * consecutive from slot_id. In both cases one ordered list of hours drives every course:
 *  - a course on the pace takes all of them; a course with its own, shorter day takes the FIRST ones;
 *  - a course that needs more hours than chosen goes on with the next slots after the last chosen one;
 *  - parallel courses share the list in programme order: the first course gets the first hour(s), the second the next ...
 *
 * ROOM: one room serves the whole programme. A course it does not suit (room kind or category rule, see RoomRules::refusal) is placed
 * in another suitable room of the branch at the same hours (a room this plan already uses first, then the exact kind, then the most
 * free seats). It is an error only when no such room has a seat, or when the chosen room suits none of the courses.
 *
 * FEE EVENTS (invoices, status `scheduled` until their issue date):
 *  - opening: registration-kind fees (+ chosen material) issued on the enrolment day, due after `billing.opening_due_days` (at the latest on the first class day);
 *  - one tuition invoice per course run: due on the run's first day, issued `billing.invoice_lead_days` before;
 *  - closing: diploma-kind fees priced for this program (+ chosen exam / board / other charges), due on the last day.
 * Amounts come from FeeRateResolver AS OF THE INVOICE'S ISSUE DATE (a future dated rate change applies to later invoices),
 * or as of the enrolment day when the price is locked (grandfathering). Discounts: per line the most favourable eligible
 * scheme applies (schemes do not stack); a manual discount competes the same way (see ManualDiscount); fines are never discounted.
 *
 * preview() returns the plan without writing; create() writes everything in ONE transaction after locking the rooms.
 */
class ScheduleGenerator
{
    public function __construct(
        private readonly FeeRateResolver $rates,
        private readonly CapacityService $capacity,
        private readonly InvoiceService $invoices,
        private readonly AuditLogger $audit,
        private readonly CurrentTenant $tenant,
        private readonly StudentTimetable $timetable,
        private readonly RoomRules $roomRules,
        private readonly ItemSlots $itemSlots,
    ) {}

    /**
     * @param  array{program_id: string, pace_plan_id: string, joining_date: string, enrolled_on?: ?string, room_id?: ?string, slot_id?: ?string, slot_ids?: ?list<string>,
     *     teacher_id?: ?int, discount_scheme_ids?: list<string>, manual_discount?: ?array{type: string, value: string, scope?: string, note?: ?string}, coupon_code?: ?string, extra_fee_type_ids?: list<string>, price_lock?: bool,
     *     course_ids?: ?list<string>, charge_registration?: bool, charge_closing?: bool, branch_id?: ?string, exclude_enrollment_id?: ?string,
     *     price_locked_as_of?: ?string, skip_discount_checks?: bool, carried_fee_type_ids?: list<string>,
     *     billed_course_ids?: list<string>}  $input  billed_course_ids (a transfer): courses the old branch has billed already
     */
    public function preview(array $input): SchedulePlan
    {
        return $this->plan($input);
    }

    /**
     * Writes the enrolment, its course runs, discounts and fee schedule (one transaction). Invoices already due for issue are
     * issued at once (they get their number). Refuses when a seat is not free (with a suggestion in the context).
     *
     * @param  array<string, mixed>  $input  same keys as preview(), plus concession_reason_id / discount_note
     */
    public function create(Student $student, array $input, ?User $actor = null): Enrollment
    {
        $actor ??= $this->tenant->user();

        $input['student_id'] = $student->id;

        return DbRules::guard(fn () => DB::transaction(function () use ($student, $input, $actor) {
            Student::hold($student->id);
            // concurrent bookings and calendar changes of the branch queue here, then the plan sees committed seats and holidays
            $branchId = $input['branch_id'] ?? $this->tenant->branchId();
            if ($branchId !== null) {
                $this->capacity->lockRooms($branchId);
            }

            $plan = $this->plan($input, lockSchemes: true);

            foreach ($plan->items as $item) {
                if ($item['room_id'] === null) {
                    continue;
                }
                $this->capacity->assertAvailable($item['room_id'], $item['slot_id'], $item['starts_on'], $item['ends_on'], $item['slot_count'],
                    $input['exclude_enrollment_id'] ?? null, ['course' => $item['course']], $item['slot_ids']);
                // concurrent programmes are fine, two classes at the same time are not
                $this->timetable->assertFree($student->id, $plan->branchId, $item['room_id'], $item['slot_id'], $item['slot_count'],
                    $item['starts_on'], $item['ends_on'], $input['exclude_enrollment_id'] ?? null, ['course' => $item['course']], $item['slot_ids']);
            }

            foreach ($plan->discounts as $d) {
                if ($d['requires_approval'] && empty($input['skip_discount_checks']) && ! ($actor?->can('enrollments.approve_discount') ?? false)) {
                    throw new RuleViolation('discount_needs_approval', __('":name" needs approval: ask a manager to enrol with this discount.', ['name' => $d['name']]));
                }
            }

            $enrollment = new Enrollment([
                'student_id' => $student->id,
                'program_id' => $plan->program['id'],
                'pace_plan_id' => $plan->pace['id'],
                'enrolled_on' => $plan->enrolledOn,
                'joining_date' => $plan->joiningDate,
                'status' => EnrollmentStatus::Active->value,
                'teacher_id' => $input['teacher_id'] ?? null,
                'price_locked_as_of' => $plan->priceLockedAsOf,
            ]);
            if (! empty($input['branch_id'])) {
                $enrollment->branch_id = $input['branch_id'];
            }
            $enrollment->created_by = $actor?->id;
            $enrollment->save();

            $itemIds = [];
            foreach ($plan->items as $item) {
                $row = EnrollmentItem::query()->create([
                    'enrollment_id' => $enrollment->id, 'course_id' => $item['course_id'], 'sequence' => $item['sequence'],
                    'room_id' => $item['room_id'], 'slot_id' => $item['slot_id'], 'slot_count' => $item['slot_count'], 'slot_ids' => $item['slot_ids'],
                    'teacher_id' => $item['lead_teacher_id'], 'starts_on' => $item['starts_on'], 'ends_on' => $item['ends_on'],
                    'planned_from' => $item['planned_from'], 'length_value' => $item['length_value'], 'length_unit' => $item['length_unit'],
                    'status' => EnrollmentItemStatus::Planned->value,
                ]);
                $itemIds[$item['sequence']] = $row->id;
                $leadId = $item['lead_teacher_id'] ?? ($input['teacher_id'] ?? null);
                foreach ($item['teachers'] as $t) {
                    if (! $t['lead'] && $t['id'] !== $leadId) {
                        EnrollmentItemTeacher::query()->create(['enrollment_item_id' => $row->id, 'teacher_id' => $t['id'], 'role' => $t['role']]);
                    }
                }
            }

            $discountIds = [];
            foreach ($plan->discounts as $d) {
                $ed = new EnrollmentDiscount([
                    'enrollment_id' => $enrollment->id, 'discount_scheme_id' => $d['scheme_id'], 'manual_scope' => $d['scope'], 'type' => $d['type'], 'value' => $d['value'],
                    'concession_reason_id' => $input['concession_reason_id'] ?? null, 'note' => $d['note'] ?? $input['discount_note'] ?? null,
                ]);
                $ed->requested_by = $actor?->id;
                $ed->approved_by = $actor?->id;
                $ed->approved_at = $actor ? now() : null;
                $ed->save();
                $discountIds[$d['scheme_id'] ?? 'manual'] = $ed->id;
            }

            $today = CarbonImmutable::today();
            foreach ($plan->invoices as $inv) {
                $invoice = new Invoice(['student_id' => $student->id, 'enrollment_id' => $enrollment->id, 'issue_date' => $inv['issue_date'], 'due_date' => $inv['due_date']]);
                $invoice->branch_id = $enrollment->branch_id;
                $invoice->due_anchor = $inv['key'] === 'opening' && ! array_filter($inv['lines'], fn ($l) => $l['item_sequence']) ? $inv['due_date'] : null; // the admission fee has its own date
                $invoice->created_by = $actor?->id;
                $invoice->save();

                foreach ($inv['lines'] as $i => $line) {
                    $l = new InvoiceLine([
                        'fee_type_id' => $line['fee_type_id'], 'enrollment_item_id' => $line['item_sequence'] ? $itemIds[$line['item_sequence']] : null,
                        'enrollment_discount_id' => $line['manual_discount'] ? $discountIds['manual'] : ($line['discount_scheme_id'] ? $discountIds[$line['discount_scheme_id']] : null),
                        'fee_rate_id' => $line['fee_rate_id'], 'description' => $line['description'], 'qty' => $line['qty'],
                        'unit_amount' => $line['unit_amount'], 'discount_amount' => $line['discount_amount'], 'sort' => $i + 1,
                    ]);
                    $l->invoice_id = $invoice->id;
                    $l->save();
                }

                if (CarbonImmutable::parse($inv['issue_date'])->lte($today) && ! ($input['leave_unissued'] ?? false)) {
                    $this->invoices->issue($invoice);
                }
            }

            $this->audit->log('enrollment.created', $enrollment, [
                'student' => $student->admission_no, 'program' => $plan->program['code'], 'pace' => $plan->pace['code'],
                'joining_date' => $plan->joiningDate, 'net' => $plan->net, 'discounts' => array_column($plan->discounts, 'code'),
            ]);
            foreach (array_filter($plan->discounts, fn ($d) => $d['manual']) as $d) {
                $this->audit->log('enrollment.manual_discount', $enrollment, [
                    'student' => $student->admission_no, 'type' => $d['type'], 'value' => $d['value'], 'scope' => $d['scope'], 'total' => $d['total'],
                    'note' => $d['note'], 'concession_reason_id' => $input['concession_reason_id'] ?? null, 'approved_by' => $actor?->id,
                ]);
            }

            return $enrollment;
        }, 3));
    }

    /** @param array<string, mixed> $in */
    private function plan(array $in, bool $lockSchemes = false): SchedulePlan
    {
        $branchId = $in['branch_id'] ?? $this->tenant->branchId()
            ?? throw new RuleViolation('branch_required', __('Pick a branch first (top bar): an enrolment belongs to one branch.'));
        $companyId = $this->tenant->companyId() ?? throw new RuleViolation('tenant_missing', __('No institute in context.'));

        /** @var Program $program */
        $program = Program::query()->findOrFail($in['program_id']);
        /** @var PacePlan $pace */
        $pace = PacePlan::query()->findOrFail($in['pace_plan_id']);
        $settings = BillingSettings::for($companyId, $branchId);
        $calendar = WorkingCalendar::for($companyId, $branchId);

        $enrolledOn = CarbonImmutable::parse($in['enrolled_on'] ?? CarbonImmutable::today())->startOfDay();
        $joining = CarbonImmutable::parse($in['joining_date'])->startOfDay();
        if ($joining->lt($enrolledOn->subDays(31))) {
            throw new RuleViolation('joining_too_early', __('The joining date is too far before the enrolment date.'));
        }

        $lockedAsOf = $in['price_locked_as_of'] ?? (! empty($in['price_lock']) ? $enrolledOn->toDateString() : null);

        // ---- courses in program order (optionally a subset, e.g. the remaining courses after a transfer)
        /** @var Collection<int, Course> $courses */
        $courses = $program->courses()->get();
        foreach ($courses as $c) {
            // a course may have its own length inside this programme
            if ($c->pivot->duration_value !== null) {
                $c->duration_value = (int) $c->pivot->duration_value;
                $c->duration_unit = $c->pivot->duration_unit;
            }
        }
        if (! empty($in['course_ids'])) {
            $wanted = array_flip($in['course_ids']);
            $courses = $courses->filter(fn (Course $c) => isset($wanted[$c->id]))->values();
        } else {
            $courses = self::chooseElectives($program, $courses, $in['elective_course_ids'] ?? null, $lockSchemes);
        }
        if ($courses->isEmpty()) {
            throw new RuleViolation('program_empty', __('This program has no courses yet. Add courses to it in the catalogue first.'));
        }

        $warnings = [];

        // ---- seat
        $roomId = $in['room_id'] ?? null;
        $slotId = $in['slot_id'] ?? null;
        if (($roomId === null) !== ($slotId === null)) {
            throw new RuleViolation('seat_incomplete', __('Pick both a room and a time slot, or neither.'));
        }

        $slotCount = 1;
        $room = $slot = null;
        $chosen = [];                 // the hours of the day the student comes, in teaching order
        $refusals = [];               // course id => why the chosen room does not suit it (null = it does)
        $roomRules = $this->roomRules->all();
        if ($slotId !== null) {
            $room = Room::allBranches()->where('branch_id', $branchId)->findOrFail($roomId);
            $chosen = array_values($in['slot_ids'] ?? []);
            if ($chosen !== []) {
                $chosen = $this->capacity->sorted($branchId, $chosen);
                $slotCount = $this->capacity->slotCountFor($pace, $this->capacity->branchSlots($branchId)->first());
                if (count($chosen) !== $slotCount) {
                    throw new RuleViolation('slot_count_invalid', __('The :pace pace needs exactly :n class hours a day; :got chosen.', ['pace' => $pace->name, 'n' => $slotCount, 'got' => count($chosen)]));
                }
                $slotId = $chosen[0];
            }
            $slot = TimeSlot::allBranches()->where('branch_id', $branchId)->findOrFail($slotId);
            if ($chosen === []) {
                $chosen = [$slotId];
                $slotCount = $this->capacity->slotCountFor($pace, $slot);
            }

            $refusals = $courses->mapWithKeys(fn (Course $c) => [$c->id => $this->roomRules->refusal($c, $room, $roomRules)])->all();
            if (! in_array(null, $refusals, true)) {
                $first = reset($refusals);
                throw new RuleViolation($first['reason'], $first['message']);
            }
        }

        // ---- course mode (programme setting, default sequential): SEQUENTIAL = one course at a time in the student's slot, course 2
        // starts the working day after course 1 ends (Regular 1 h, Fast track 2 h = ~half the days, Crash 4 h = ~a quarter);
        // PARALLEL = every course from the joining day, the pace's daily slots split between them (course A the first hour(s), B next).
        $parallel = $program->courseMode() === 'parallel' && $courses->count() > 1;
        $parallelSlots = null;
        if ($parallel) {
            $paceSlots = $slot !== null ? $this->capacity->slotCountFor($pace, $slot) : max(1, (int) floor((float) $pace->hours_per_day));
            $parallelSlots = intdiv($paceSlots, $courses->count());
            if ($parallelSlots < 1) {
                throw new RuleViolation('parallel_needs_hours', __(':n courses in parallel need at least :n class hours a day. Choose a faster pace, fewer courses, or run them one after another.', ['n' => $courses->count()]));
            }
        }

        // ---- teachers: an explicit choice leads every run; otherwise each course's default teachers (sort 1 leads)
        $explicitTeacher = $in['teacher_id'] ?? null;
        $defaults = CourseTeacher::query()->whereIn('course_id', $courses->pluck('id'))
            ->join('users', 'users.id', '=', 'course_teachers.teacher_id')->where('users.is_active', true)
            ->orderBy('course_teachers.sort')->get(['course_teachers.course_id', 'course_teachers.teacher_id', 'course_teachers.role', 'users.name'])
            ->groupBy('course_id');
        $explicitName = $explicitTeacher ? User::query()->whereKey($explicitTeacher)->value('name') : null;

        // ---- course runs on working days (fixed-length courses use their own length, pace courses credit hours / daily hours)
        $items = [];
        $cursor = $calendar->firstWorkingDayFrom($joining);
        $firstDay = $cursor;
        $slotOffset = 0;
        $full = false;
        $suggestion = null;
        $clash = null;
        $studentId = $in['student_id'] ?? null;

        foreach ($courses->values() as $i => $course) {
            $start = $parallel ? $firstDay : $cursor;
            if ($parallel && $course->hours_per_day === null) {
                // this course's share of the day: its slots x slot length (or the hours when no seat is chosen yet)
                $course->hours_per_day = $slot !== null ? $parallelSlots * CapacityService::slotMinutes($slot) / 60 : (float) $pace->hours_per_day / $courses->count();
            }
            $end = $course->runEnd($pace, $calendar, $start);
            $days = $calendar->workingDaysBetween($start, $end);
            [$length, $unit] = $course->runLength($pace);
            $free = null;
            $itemSlots = $slot !== null ? $this->capacity->slotCountForHours($course->dailyHours($pace), $slot) : 1;
            $hours = ['slot_id' => null, 'slot_count' => $itemSlots, 'slot_ids' => null];
            $itemRoom = $room;
            $exclude = $in['exclude_enrollment_id'] ?? null;

            if ($room !== null) {
                $ids = array_slice($this->capacity->extend($branchId, $chosen, $slotOffset + $itemSlots), $slotOffset);
                $slotOffset += $parallel ? $itemSlots : 0;
                $hours = ItemSlots::columns($ids);
                $suitable = fn () => Room::allBranches()->where('branch_id', $branchId)->where('is_active', true)->get()
                    ->filter(fn (Room $r) => $this->roomRules->refusal($course, $r, $roomRules) === null);

                if ($refusals[$course->id] !== null) {
                    $itemRoom = $this->placeElsewhere($suitable(), $course, $hours, $start, $end, $exclude, array_column($items, 'room_id'));
                    if ($itemRoom === null) {
                        throw new RuleViolation($refusals[$course->id]['reason'], $refusals[$course->id]['message'].' '.
                            __('No other suitable room has a free seat at these hours.'), ['course' => $course->name]);
                    }
                }

                $free = $this->capacity->freeSeats($itemRoom->id, $hours['slot_id'], $start, $end, $itemSlots, $exclude, $hours['slot_ids']);
                if ($free === 0 && ! $full) {
                    $full = true;
                    $suggestion = $this->capacity->suggest($branchId, $itemRoom->id, $hours['slot_id'], $start, $end, $itemSlots, $exclude,
                        $hours['slot_ids'], $suitable()->pluck('id')->all());
                }
                if ($studentId !== null && $clash === null) {
                    $clash = $this->timetable->clash($studentId, $branchId, $hours['slot_id'], $itemSlots, $start->toDateString(), $end->toDateString(), $exclude, $hours['slot_ids']);
                }
            }

            $teachers = [];
            if ($explicitTeacher) {
                $teachers[] = ['id' => (int) $explicitTeacher, 'name' => $explicitName, 'role' => null, 'lead' => true];
            }
            foreach ($defaults->get($course->id, collect()) as $d) {
                if ((int) $d->teacher_id === (int) $explicitTeacher) {
                    continue;
                }
                $teachers[] = ['id' => (int) $d->teacher_id, 'name' => $d->name, 'role' => $d->role, 'lead' => $teachers === []];
            }

            $items[] = [
                'sequence' => $i + 1, 'course_id' => $course->id, 'course_code' => $course->code, 'course' => $course->name, 'course_ur' => $course->name_ur,
                'credit_hours' => $course->credit_hours, 'days' => $days, 'starts_on' => $start->toDateString(), 'ends_on' => $end->toDateString(),
                'planned_from' => $parallel || $i === 0 ? $start->toDateString() : null, 'length_value' => $length, 'length_unit' => $unit->value,
                'room_id' => $itemRoom?->id, 'room' => $itemRoom?->name, 'room_moved' => $itemRoom?->id !== $roomId, ...$hours,
                'time' => $room !== null ? $this->itemSlots->label($branchId, (object) $hours) : null, 'free_seats' => $free,
                'fixed_length' => $course->hasFixedDuration() ? $course->duration_value.' '.$course->duration_unit->value : null,
                'teachers' => $teachers, 'lead_teacher_id' => $teachers[0]['id'] ?? null,
            ];
            $cursor = $calendar->nextWorkingDay($end);
        }
        if ($clash !== null) {
            $warnings[] = __('Time clash: this student already attends :course at :time (:from to :to). Pick another slot.', [
                'course' => $clash['course'], 'time' => $clash['time'],
                'from' => CarbonImmutable::parse($clash['starts_on'])->format('d-M-Y'), 'to' => CarbonImmutable::parse($clash['ends_on'])->format('d-M-Y')]);
        }

        // ---- discounts
        $schemes = $this->schemes($in, $enrolledOn, $lockSchemes);
        $trusted = ! empty($in['skip_discount_checks']);
        $manual = ManualDiscount::from($in['manual_discount'] ?? null, $settings, $trusted);

        // ---- fee types
        // `carried_fee_type_ids` (a transfer): the fees still pending at the old branch. They are charged even when their type was
        // switched off since, and then INSTEAD of an active type of the same kind that was not on them (never both).
        $carried = array_flip($in['carried_fee_type_ids'] ?? []);
        $active = FeeType::query()->where('is_active', true)->orderBy('sort')->get();
        $retired = $carried === [] ? collect() : FeeType::query()->where('is_active', false)->whereIn('id', array_keys($carried))->orderBy('sort')->get();
        $types = $active->reject(fn (FeeType $t) => ! isset($carried[$t->id]) && $retired->contains(fn (FeeType $r) => $r->kind === $t->kind))
            ->concat($retired)->sortBy('sort')->values();
        $extraIds = array_flip($in['extra_fee_type_ids'] ?? []) + $carried;
        $rateDate = fn (CarbonImmutable $issue) => $lockedAsOf ?? $issue->toDateString();

        $line = function (FeeType $type, $rate, string $description, ?int $itemSeq) use ($schemes): array {
            $gross = number_format((float) $rate->amount, 2, '.', '');
            [$disc, $schemeId] = ['0.00', null];
            if ($type->kind !== FeeKind::Fine) {
                foreach ($schemes as $s) {
                    $d = self::discountFor($s, $gross, $type->kind);
                    if (Money::cmp($d, $disc) > 0) {
                        [$disc, $schemeId] = [$d, $s->id];
                    }
                }
            }

            return ['fee_type_id' => $type->id, 'fee_type' => $type->name, 'fee_kind' => $type->kind->value, 'description' => mb_substr($description, 0, 160),
                'qty' => 1, 'unit_amount' => $gross, 'discount_amount' => $disc, 'amount' => Money::sub($gross, $disc),
                'fee_rate_id' => $rate->id, 'discount_scheme_id' => $schemeId, 'manual_discount' => false, 'item_sequence' => $itemSeq];
        };

        $invoices = [];
        $optional = [];

        // single billing mode (short courses): every fee in ONE invoice, issued today, due on the first class
        $single = $program->billing_mode === BillingMode::Single;

        // opening invoice
        $openIssue = $enrolledOn;
        $openLines = [];
        foreach ($types as $type) {
            $isReg = $type->kind === FeeKind::Registration;
            $isExtra = $type->kind === FeeKind::Material && isset($extraIds[$type->id]);
            if (($isReg && ($in['charge_registration'] ?? true)) || $isExtra) {
                $rate = $this->rates->resolve($type, null, $program, $pace, $branchId, $rateDate($openIssue));
                if ($rate !== null && (float) $rate->amount > 0) {
                    $openLines[] = $line($type, $rate, $type->name, null);
                }
            }
        }
        if ($openLines !== []) {
            // due after the grace days, but never after the first class (paid before the course starts)
            $openDue = $openIssue->addDays($settings->openingDueDays());
            $firstStart = CarbonImmutable::parse($items[0]['starts_on']);
            $openDue = $openDue->gt($firstStart) ? ($firstStart->lt($openIssue) ? $openIssue : $firstStart) : $openDue;
            $invoices[] = $this->invoiceRow('opening', 'opening', __('Admission'), $openIssue, $openDue, null, $openLines);
        }

        // one tuition invoice per course run
        $tuitionTypes = $types->filter(fn (FeeType $t) => $t->kind === FeeKind::Tuition);
        foreach ($items as $item) {
            if (in_array($item['course_id'], $in['billed_course_ids'] ?? [], true)) {
                continue;
            }
            $start = CarbonImmutable::parse($item['starts_on']);
            $issue = $single ? $enrolledOn : $start->subDays($settings->invoiceLeadDays());
            $issue = $issue->lt($enrolledOn) ? $enrolledOn : $issue;
            $course = $courses->firstWhere('id', $item['course_id']);
            $tuition = function (Collection $of) use ($line, $course, $program, $pace, $branchId, $rateDate, $issue, $item): array {
                $lines = [];
                foreach ($of as $type) {
                    $rate = $this->rates->resolve($type, $course, $program, $pace, $branchId, $rateDate($issue));
                    if ($rate !== null) {
                        $lines[] = $line($type, $rate, __('Tuition: :course', ['course' => $course->name]), $item['sequence']);
                    }
                }

                return $lines;
            };
            // a switched-off type may have no rate at the new branch: then the active ones
            $lines = $tuition($tuitionTypes) ?: $tuition($active->filter(fn (FeeType $t) => $t->kind === FeeKind::Tuition));
            if ($lines === []) {
                throw new RuleViolation('fee_rate_missing', __('No tuition fee rate is defined for :course on :date. Add one in Fees > Rates.', [
                    'course' => $course->name, 'date' => $issue->format('d-M-Y')]));
            }
            $due = $start->lt($issue) ? $issue : $start;
            $invoices[] = $this->invoiceRow('item:'.$item['sequence'], 'tuition', $course->name, $issue, $due, $item['sequence'], $lines);
        }

        // closing invoice (certificate / diploma / exam ...)
        $lastEnd = CarbonImmutable::parse(end($items)['ends_on']);
        $closeIssue = $single ? $enrolledOn : $lastEnd->subDays($settings->closingLeadDays());
        $closeIssue = $closeIssue->lt($enrolledOn) ? $enrolledOn : $closeIssue;
        $closeLines = [];
        foreach ($types as $type) {
            if (! in_array($type->kind, [FeeKind::Diploma, FeeKind::Exam, FeeKind::Other, FeeKind::Material], true)) {
                continue;
            }
            $rate = $this->rates->resolve($type, null, $program, $pace, $branchId, $rateDate($closeIssue));
            if ($rate === null || (float) $rate->amount <= 0) {
                continue;
            }
            $auto = $type->kind === FeeKind::Diploma && $rate->program_id === $program->id;
            if (! $auto) {
                $optional[] = ['fee_type_id' => $type->id, 'name' => $type->name, 'name_ur' => $type->name_ur, 'kind' => $type->kind->value,
                    'amount' => number_format((float) $rate->amount, 2, '.', ''), 'selected' => isset($extraIds[$type->id])];
            }
            if (($auto || isset($extraIds[$type->id])) && $type->kind !== FeeKind::Material && ($in['charge_closing'] ?? true)) {
                $closeLines[] = $line($type, $rate, $type->name, null);
            }
        }
        if ($closeLines !== []) {
            $invoices[] = $this->invoiceRow('closing', 'closing', __('Certificate'), $closeIssue, $lastEnd, null, $closeLines);
        }

        if ($single && $invoices !== []) {
            $firstStart = CarbonImmutable::parse($items[0]['starts_on']);
            $lines = array_merge(...array_map(fn ($inv) => $inv['lines'], $invoices));
            $invoices = [$this->invoiceRow('opening', 'opening', __('Course fee'), $enrolledOn, $firstStart->lt($enrolledOn) ? $enrolledOn : $firstStart, null, $lines)];
        }

        // the manual discount needs every line of the plan (a flat amount is spread over them)
        if ($manual !== null) {
            $invoices = array_map(self::sums(...), $manual->apply($invoices, $trusted ? null : $settings));
        }

        // running balance like an amortization table: admission first, then courses by date, certificate last
        // a due date never falls on a weekly off day or holiday: it moves to the next working day
        foreach ($invoices as &$inv) {
            $inv['due_date'] = $calendar->firstWorkingDayFrom($inv['due_date'])->toDateString();
            if ($inv['issue_date'] > $inv['due_date']) {
                $inv['issue_date'] = $inv['due_date'];
            }
        }
        unset($inv);

        $rank = fn (array $i) => match (true) {
            $i['key'] === 'opening' => 0, $i['key'] === 'closing' => 2, default => 1
        };
        usort($invoices, fn ($a, $b) => [$rank($a), $a['due_date'], $a['issue_date']] <=> [$rank($b), $b['due_date'], $b['issue_date']]);
        $gross = $disc = '0.00';
        foreach ($invoices as $inv) {
            $gross = Money::add($gross, $inv['subtotal']);
            $disc = Money::add($disc, $inv['discount']);
        }
        $remaining = Money::sub($gross, $disc);
        foreach ($invoices as &$inv) {
            $remaining = Money::sub($remaining, $inv['total']);
            $inv['balance_after'] = $remaining;
        }
        unset($inv);

        $discountRows = $schemes->map(function (DiscountScheme $s) use ($invoices) {
            $total = '0.00';
            foreach ($invoices as $inv) {
                foreach ($inv['lines'] as $l) {
                    if ($l['discount_scheme_id'] === $s->id) {
                        $total = Money::add($total, $l['discount_amount']);
                    }
                }
            }

            return ['scheme_id' => $s->id, 'manual' => false, 'scope' => null, 'note' => null, 'code' => $s->code, 'name' => $s->name, 'type' => $s->type->value, 'value' => (string) $s->value,
                'coupon_code' => $s->coupon_code, 'requires_approval' => (bool) $s->requires_approval, 'total' => $total];
        })->values()->all();

        if ($manual !== null) {
            $given = array_filter(array_merge(...array_column($invoices, 'lines')), fn ($l) => $l['manual_discount']);
            $discountRows[] = ['scheme_id' => null, 'manual' => true, 'scope' => $manual->scope, 'note' => $manual->note, 'code' => 'MANUAL', 'name' => __('Manual discount'),
                'type' => $manual->type, 'value' => $manual->value, 'coupon_code' => null, 'requires_approval' => true, 'total' => Money::add('0', ...array_column($given, 'discount_amount'))];
        }

        foreach ($discountRows as $d) {
            if ($d['total'] === '0.00') {
                $warnings[] = __('":name" does not reduce any fee of this program.', ['name' => $d['name']]);
            }
        }

        return new SchedulePlan(
            branchId: $branchId,
            clash: $clash,
            program: ['id' => $program->id, 'code' => $program->code, 'name' => $program->name, 'name_ur' => $program->name_ur],
            pace: ['id' => $pace->id, 'code' => $pace->code, 'name' => $pace->name, 'name_ur' => $pace->name_ur, 'hours_per_day' => (string) $pace->hours_per_day],
            slotCount: $slotCount,
            enrolledOn: $enrolledOn->toDateString(),
            joiningDate: $items[0]['starts_on'],
            priceLockedAsOf: $lockedAsOf,
            items: $items,
            invoices: $invoices,
            discounts: $discountRows,
            optionalFees: $optional,
            gross: $gross,
            discount: $disc,
            net: Money::sub($gross, $disc),
            full: $full,
            suggestion: $suggestion,
            warnings: $warnings,
        );
    }

    /**
     * Required courses + the chosen electives, in programme order. Each elective group needs min..max choices. Without a
     * choice ($chosen null) a preview takes the first `min_select` courses of each group; saving ($strict) insists on a choice.
     *
     * @param  Collection<int, Course>  $courses
     * @param  list<string>|null  $chosen
     * @return Collection<int, Course>
     */
    public static function chooseElectives(Program $program, Collection $courses, ?array $chosen, bool $strict): Collection
    {
        if (! $courses->contains(fn (Course $c) => $c->pivot->elective_group_id !== null)) {
            return $courses->values();
        }
        $groups = ProgramElectiveGroup::query()->where('program_id', $program->id)->orderBy('sort')->get();
        if ($chosen === null && $strict) {
            throw new RuleViolation('electives_required', __('This programme has optional courses: choose them first.'));
        }
        $pick = [];
        foreach ($groups as $g) {
            $options = $courses->filter(fn (Course $c) => $c->pivot->elective_group_id === $g->id)->pluck('id')->all();
            $selected = $chosen === null ? array_slice($options, 0, $g->min_select) : array_values(array_intersect($options, $chosen));
            if (count($selected) < $g->min_select || count($selected) > $g->max_select) {
                throw new RuleViolation('electives_invalid', $g->min_select === $g->max_select
                    ? __('Choose exactly :n course(s) in ":group".', ['n' => $g->min_select, 'group' => $g->name])
                    : __('Choose :min to :max courses in ":group".', ['min' => $g->min_select, 'max' => $g->max_select, 'group' => $g->name]));
            }
            array_push($pick, ...$selected);
        }
        $pick = array_flip($pick);

        return $courses->filter(fn (Course $c) => $c->pivot->elective_group_id === null || isset($pick[$c->id]))->values();
    }

    /**
     * Discount of one line (DiscountScheme::discountFor needs bcmath, which is not guaranteed): percent of the line or the flat
     * value, never more than the line; schemes limited to fee kinds only apply to those kinds.
     */
    public static function discountFor(DiscountScheme $s, string $gross, FeeKind $kind): string
    {
        if ($s->feeKinds->isNotEmpty() && ! $s->feeKinds->contains(fn ($k) => ($k->fee_kind instanceof FeeKind ? $k->fee_kind : FeeKind::tryFrom((string) $k->fee_kind)) === $kind)) {
            return '0.00';
        }
        $value = $s->type === DiscountType::Percent ? Money::percent($gross, (string) $s->value) : Money::norm((string) $s->value);

        return Money::min($value, $gross);
    }

    /** @param list<array<string, mixed>> $lines */
    private function invoiceRow(string $key, string $kind, string $title, CarbonImmutable $issue, CarbonImmutable $due, ?int $seq, array $lines): array
    {
        return self::sums(['key' => $key, 'kind' => $kind, 'title' => $title, 'issue_date' => $issue->toDateString(), 'due_date' => $due->toDateString(),
            'item_sequence' => $seq, 'lines' => $lines, 'subtotal' => '0.00', 'discount' => '0.00', 'total' => '0.00', 'balance_after' => '0.00']);
    }

    /** Totals of an invoice row from its lines. @param array<string, mixed> $inv @return array<string, mixed> */
    private static function sums(array $inv): array
    {
        $sub = $disc = '0.00';
        foreach ($inv['lines'] as $l) {
            $sub = Money::add($sub, Money::mul($l['unit_amount'], (int) $l['qty']));
            $disc = Money::add($disc, $l['discount_amount']);
        }

        return ['subtotal' => $sub, 'discount' => $disc, 'total' => Money::sub($sub, $disc)] + $inv;
    }

    /**
     * Another room for a course the chosen room does not suit: free at the same hours for the whole run. A room this plan already
     * uses comes first (the student changes rooms as little as possible), then the exact room kind, then the most free seats.
     *
     * @param  Collection<int, Room>  $rooms  rooms that suit the course
     * @param  array{slot_id: string, slot_count: int, slot_ids: list<string>|null}  $hours
     * @param  list<string|null>  $used
     */
    private function placeElsewhere(Collection $rooms, Course $course, array $hours, CarbonImmutable $from, CarbonImmutable $to, ?string $exclude, array $used): ?Room
    {
        return $rooms->map(fn (Room $r) => [$r, $this->capacity->freeSeats($r->id, $hours['slot_id'], $from, $to, $hours['slot_count'], $exclude, $hours['slot_ids'])])
            ->filter(fn ($x) => $x[1] > 0)
            ->sortBy(fn ($x) => [in_array($x[0]->id, $used, true) ? 0 : 1, $x[0]->kind === $course->room_kind ? 0 : 1, -$x[1], $x[0]->name])
            ->first()[0] ?? null;
    }

    /**
     * Chosen schemes + coupon, validated (active, in period, redemptions left). With $lock the scheme rows are locked so two
     * enrolments cannot both take the last redemption of a coupon.
     *
     * @param  array<string, mixed>  $in
     * @return Collection<int, DiscountScheme>
     */
    private function schemes(array $in, CarbonImmutable $on, bool $lock): Collection
    {
        $ids = array_values(array_unique(array_filter($in['discount_scheme_ids'] ?? [])));
        $coupon = strtoupper(trim((string) ($in['coupon_code'] ?? '')));
        $date = $on->toDateString();

        // promotions hook (offers & coupons module): an offer's coupon code becomes that offer's scheme after its own rules pass
        if (($promoScheme = CouponGuard::resolve($in, $on, $lock)) !== null) {
            $ids[] = $promoScheme;
            $coupon = '';
        }

        $query = DiscountScheme::query()->with('feeKinds')->where(function ($q) use ($ids, $coupon) {
            $q->whereIn('id', $ids ?: ['00000000-0000-0000-0000-000000000000']);
            if ($coupon !== '') {
                $q->orWhere('coupon_code', $coupon);
            }
        });
        if ($lock) {
            $query->lockForUpdate();
        }
        $schemes = $query->get();

        if ($coupon !== '' && ! $schemes->contains('coupon_code', $coupon)) {
            throw new RuleViolation('coupon_invalid', __('Coupon ":code" does not exist.', ['code' => $coupon]));
        }
        if (count($ids) > $schemes->whereIn('id', $ids)->count()) {
            throw new RuleViolation('discount_invalid', __('A chosen discount no longer exists.'));
        }

        foreach ($schemes as $s) {
            if (! $s->is_active || ($s->valid_from && $s->valid_from->toDateString() > $date) || ($s->valid_to && $s->valid_to->toDateString() < $date)) {
                throw new RuleViolation('discount_expired', __('":name" is not valid on :date.', ['name' => $s->name, 'date' => $on->format('d-M-Y')]));
            }
            if ($s->max_redemptions !== null && empty($in['skip_discount_checks'])) {
                $used = EnrollmentDiscount::query()->where('discount_scheme_id', $s->id)
                    ->when($in['exclude_enrollment_id'] ?? null, fn ($q, $id) => $q->where('enrollment_id', '<>', $id))->count();
                if ($used >= $s->max_redemptions) {
                    throw new RuleViolation('discount_exhausted', __('":name" has been used the maximum :n times.', ['name' => $s->name, 'n' => $s->max_redemptions]));
                }
            }
        }

        return $schemes->values();
    }
}
