<?php

namespace App\Http\Controllers\Certificates;

use App\Enums\AttendanceStatus;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Certificates\MarkAttendanceRequest;
use App\Models\Academic\EnrollmentItem;
use App\Services\Certificates\Assessment\AttendanceService;
use App\Services\Certificates\Assessment\ItemAccess;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** One-tap attendance for the students of a room + slot on a day (default: the slot running now). */
class AttendanceController extends CertificatesController
{
    public function __construct(private readonly AttendanceService $attendance) {}

    public function index(Request $request): Response
    {
        $user = $this->user($request);

        if ($this->tenant()->branchId() === null) {
            return Inertia::render('Certificates/Attendance/Index', ['needs_branch' => true]);
        }

        $now = $this->attendance->now();
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', (string) $request->query('date')) ? (string) $request->query('date') : $now->toDateString();
        $date = CarbonImmutable::parse($date)->isAfter($now) ? $now->toDateString() : $date;
        $slots = $this->attendance->slots()->values();
        $rooms = $this->attendance->rooms()->values();

        $slotId = $slots->firstWhere('id', (string) $request->query('slot'))?->id
            ?? ($date === $now->toDateString() ? $this->attendance->slotAt($slots, $now)?->id : null)
            ?? $slots->first()?->id;
        $roomId = $rooms->firstWhere('id', (string) $request->query('room'))?->id ?? null;

        // no room chosen: the first room that has a run in this slot, else the first room
        if ($roomId === null && $slotId !== null) {
            foreach ($rooms as $room) {
                if ($this->attendance->runs($user, $date, $room->id, $slotId)->isNotEmpty()) {
                    $roomId = $room->id;
                    break;
                }
            }
        }
        $roomId ??= $rooms->first()?->id;

        $runs = $roomId && $slotId ? $this->attendance->runs($user, $date, $roomId, $slotId) : collect();

        return Inertia::render('Certificates/Attendance/Index', [
            'needs_branch' => false,
            'date' => $date,
            'today' => $now->toDateString(),
            'closed' => $this->attendance->closed((string) $this->tenant()->companyId(), $this->tenant()->branchId(), $date),
            'room_id' => $roomId,
            'slot_id' => $slotId,
            'now_slot_id' => $this->attendance->slotAt($slots, $now)?->id,
            'rooms' => $rooms->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->all(),
            'slots' => $slots->map(fn ($s) => ['id' => $s->id, 'label' => $s->label, 'starts' => substr((string) $s->starts_at, 0, 5), 'ends' => substr((string) $s->ends_at, 0, 5)])->all(),
            'runs' => $runs->map(fn (EnrollmentItem $i) => [
                'id' => $i->id,
                'student' => $i->enrollment->student->full_name,
                'admission_no' => $i->enrollment->student->admission_no,
                'course' => $i->course->name,
                'status' => $i->attendance->first()?->status->value,
            ])->all(),
        ]);
    }

    public function mark(MarkAttendanceRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $item = ItemAccess::find($user, (string) $request->validated('item'));
        $row = $this->attendance->mark($item, $request->validated('date'), AttendanceStatus::from($request->validated('status')), $user);

        return response()->json(['id' => $item->id, 'status' => $row->status->value]);
    }

    public function markAll(MarkAttendanceRequest $request): JsonResponse
    {
        $user = $this->user($request);
        $date = $request->validated('date');
        $status = AttendanceStatus::from($request->validated('status'));
        $runs = $this->attendance->runs($user, $date, $request->validated('room'), $request->validated('slot'));

        if ($runs->isEmpty()) {
            throw new RuleViolation('attendance_no_students', __('There are no students in this room and slot on that day.'));
        }

        // only students not yet marked: a second tap never overwrites an absence the teacher already recorded
        $todo = $runs->filter(fn (EnrollmentItem $i) => $i->attendance->isEmpty());
        $n = $this->attendance->markMany($todo, $date, $status, $user);

        return response()->json(['marked' => $n, 'skipped' => $runs->count() - $n, 'status' => $status->value, 'ids' => $todo->pluck('id')->values()->all()]);
    }
}
