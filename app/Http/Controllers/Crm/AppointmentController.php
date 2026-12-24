<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Http\Requests\Crm\AppointmentRequest;
use App\Models\Academic\Room;
use App\Models\Crm\Appointment;
use App\Models\Crm\Lead;
use App\Models\Student\Student;
use App\Services\Crm\AppointmentService;
use App\Services\Crm\Phone;
use App\Services\Messaging\MessagingSettings;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

class AppointmentController extends Controller
{
    use CrmSupport;

    public function __construct(private readonly AppointmentService $service) {}

    /** Day / week calendar (the page loads one range at a time; navigation is a normal Inertia visit). */
    public function index(Request $request): Response
    {
        $tz = MessagingSettings::timezone();
        $view = $request->query('view') === 'day' ? 'day' : 'week';
        $date = $this->date((string) $request->query('date'), $tz);
        $from = $view === 'day' ? $date->startOfDay() : $date->startOfWeek(CarbonInterface::MONDAY);
        $to = $view === 'day' ? $from->addDay() : $from->addDays(7);
        $staff = $request->query('staff');

        $rows = Appointment::query()->with(['staff:id,name', 'room:id,name'])
            ->where('starts_at', '>=', $from->setTimezone(config('app.timezone')))->where('starts_at', '<', $to->setTimezone(config('app.timezone')))
            ->when($staff === 'me', fn ($q) => $q->where('staff_id', $request->user()->id))
            ->when(is_numeric($staff), fn ($q) => $q->where('staff_id', (int) $staff))
            ->orderBy('starts_at')->limit(600)->get();

        $user = $request->user();

        return Inertia::render('Crm/Appointments/Index', [
            'appointments' => $rows->map(fn (Appointment $a) => $this->row($a, $tz))->all(),
            'range' => ['view' => $view, 'date' => $date->toDateString(), 'from' => $from->toDateString(), 'to' => $to->subDay()->toDateString(), 'today' => CarbonImmutable::now($tz)->toDateString(), 'tz' => $tz],
            'options' => $this->options($request),
            'filters' => ['staff' => $staff ?: null],
            'can' => ['manage' => $user->can('appointments.manage'), 'leads' => $user->can('crm.view'), 'students' => $user->can('students.view')],
            'prefill' => $this->prefill($request),
        ]);
    }

    public function store(AppointmentRequest $request): JsonResponse
    {
        $a = $this->service->create($this->input($request), $request->user());
        Flash::success(__('Appointment booked.'));

        return response()->json(['id' => $a->id], 201);
    }

    public function update(AppointmentRequest $request, Appointment $appointment): JsonResponse
    {
        $this->service->update($appointment, $this->input($request));
        Flash::success(__('Appointment saved.'));

        return response()->json(['id' => $appointment->id]);
    }

    public function status(Request $request, Appointment $appointment): RedirectResponse
    {
        $d = $request->validate(['status' => ['required', 'in:'.implode(',', Appointment::STATUSES)]]);
        $this->service->setStatus($appointment, $d['status'], $request->user());
        Flash::success(__('Appointment updated.'));

        return back();
    }

    /** Warns about overlaps for the same staff member or room. */
    public function conflicts(Request $request): JsonResponse
    {
        $d = $request->validate(['starts_at' => ['required', 'date'], 'duration_minutes' => ['required', 'integer', 'between:5,600'], 'staff_id' => ['nullable', 'integer'], 'room_id' => ['nullable', 'uuid'],
            'except' => ['nullable', 'uuid'], 'branch_id' => ['nullable', 'uuid']]);
        $tz = MessagingSettings::timezone();
        $branch = app(CurrentTenant::class)->branchId() ?? (in_array($d['branch_id'] ?? '', $this->accessibleBranches($request), true) ? $d['branch_id'] : null);
        $found = $this->service->conflicts(CarbonImmutable::parse($d['starts_at'], $tz)->setTimezone(config('app.timezone')), (int) $d['duration_minutes'], isset($d['staff_id']) ? (int) $d['staff_id'] : null, $d['room_id'] ?? null, $d['except'] ?? null, $branch);

        return response()->json(['conflicts' => array_map(fn (Appointment $a) => [
            'id' => $a->id, 'with' => $a->contact_name, 'starts_at' => $a->starts_at->setTimezone($tz)->toIso8601String(), 'duration' => $a->duration_minutes,
            'staff' => $a->staff?->name, 'room' => $a->room?->name, 'same_staff' => isset($d['staff_id']) && $a->staff_id === (int) $d['staff_id'], 'same_room' => isset($d['room_id']) && $a->room_id === $d['room_id'],
        ], $found)]);
    }

    /** Find a lead (or student, when the user may see students) to attach to an appointment. */
    public function people(Request $request): JsonResponse
    {
        $q = trim((string) $request->query('q'));

        if (mb_strlen($q) < 2) {
            return response()->json(['data' => []]);
        }

        $like = '%'.str_replace(['%', '_'], ['\%', '\_'], mb_strtolower($q)).'%';
        $phone = Phone::normalize($q);
        $out = [];

        foreach (Lead::query()->whereIn('status', Lead::OPEN)->where(fn ($w) => $w->whereRaw('lower(name) like ?', [$like])->when($phone, fn ($x) => $x->orWhere('phone', $phone)))->orderBy('name')->limit(8)->get(['id', 'name', 'phone']) as $l) {
            $out[] = ['type' => 'lead', 'id' => $l->id, 'name' => $l->name, 'phone' => $l->phone];
        }

        if ($request->user()->can('students.view')) {
            $students = Student::query()->whereRaw("lower(first_name || ' ' || coalesce(last_name, '')) like ?", [$like])->orderBy('first_name')->limit(8)->get(['id', 'first_name', 'last_name', 'admission_no']);

            foreach ($students as $s) {
                $out[] = ['type' => 'student', 'id' => $s->id, 'name' => trim($s->first_name.' '.$s->last_name), 'phone' => null, 'admission_no' => $s->admission_no];
            }
        }

        return response()->json(['data' => $out]);
    }

    /** @return array<string, mixed> */
    private function input(Request $request): array
    {
        $d = $request->validated();
        $d['starts_at'] = CarbonImmutable::parse($d['starts_at'], MessagingSettings::timezone())->setTimezone(config('app.timezone'));

        return $d;
    }

    /** @return array<string, mixed> */
    private function row(Appointment $a, string $tz): array
    {
        $start = $a->starts_at->setTimezone($tz);

        return [
            'id' => $a->id, 'kind' => $a->kind, 'status' => $a->status, 'contact_name' => $a->contact_name, 'contact_phone' => $a->contact_phone, 'lead_id' => $a->lead_id, 'student_id' => $a->student_id,
            'start' => $start->format('Y-m-d\TH:i'), 'date' => $start->toDateString(), 'time' => $start->format('H:i'), 'duration' => $a->duration_minutes, 'staff_id' => $a->staff_id, 'staff' => $a->staff?->name,
            'room_id' => $a->room_id, 'room' => $a->room?->name, 'notes' => $a->notes, 'remind_before_minutes' => $a->remind_before_minutes,
        ];
    }

    /** @return array<string, mixed> */
    private function options(Request $request): array
    {
        return [
            'staff' => $this->staff('appointments.view'), 'rooms' => Room::query()->active()->orderBy('name')->get(['id', 'name'])->map(fn ($r) => ['id' => $r->id, 'name' => $r->name])->all(),
            'kinds' => Appointment::KINDS, 'branches' => $this->branchChoices($request),
        ];
    }

    /** "Book appointment" from a lead page opens the dialog with that person already chosen. @return array<string, mixed>|null */
    private function prefill(Request $request): ?array
    {
        $id = (string) $request->query('lead');

        if ($id === '' || ! Str::isUuid($id)) {
            return null;
        }

        $lead = Lead::query()->find($id);

        return $lead ? ['type' => 'lead', 'id' => $lead->id, 'name' => $lead->name, 'phone' => $lead->phone] : null;
    }

    private function date(string $raw, string $tz): CarbonImmutable
    {
        try {
            return $raw !== '' ? CarbonImmutable::parse($raw, $tz)->startOfDay() : CarbonImmutable::now($tz)->startOfDay();
        } catch (\Throwable) {
            return CarbonImmutable::now($tz)->startOfDay();
        }
    }
}
