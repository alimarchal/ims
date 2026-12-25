<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\CourseCategory;
use App\Enums\RoomKind;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Catalog\RoomRequest;
use App\Http\Requests\Catalog\RoomRulesRequest;
use App\Http\Requests\Catalog\TimeSlotRequest;
use App\Models\Academic\EnrollmentItem;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\RoomRules;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ItemSlots;
use App\Support\Database\Sql;
use Illuminate\Database\QueryException;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Inertia\Inertia;
use Inertia\Response;

/** Rooms (capacity) and time slots of the current branch, one page with two tabs. */
class RoomController extends CatalogController
{
    public function index(Request $request): Response
    {
        $tab = $request->query('tab') === 'slots' ? 'slots' : 'rooms';
        $filters = array_filter(array_map('strval', array_filter((array) $request->query('filter', []), 'is_scalar')), fn ($v) => $v !== '');
        $kinds = array_intersect(explode(',', $filters['kind'] ?? ''), RoomKind::values());
        $like = '%'.($filters['q'] ?? '').'%';
        $status = fn ($q) => match ($filters['status'] ?? 'active') {
            'all' => $q,
            'inactive' => $q->where('is_active', false),
            default => $q->where('is_active', true),
        };

        $rooms = Room::query()->with('branch:id,name,code')->tap($status)
            ->when($tab === 'rooms', fn ($q) => $q->when(isset($filters['q']), fn ($w) => $w->where(fn ($x) => $x->where('name', Sql::ilike(), $like)->orWhere('equipment_notes', Sql::ilike(), $like)))
                ->when($kinds, fn ($w) => $w->whereIn('kind', $kinds))
                ->when(is_numeric($filters['seats_min'] ?? null), fn ($w) => $w->where('capacity', '>=', (int) $filters['seats_min']))
                ->when(is_numeric($filters['seats_max'] ?? null), fn ($w) => $w->where('capacity', '<=', (int) $filters['seats_max'])))
            ->orderBy('branch_id')->orderBy('name')->get();
        $slots = TimeSlot::query()->with('branch:id,name,code')->tap($status)
            ->when($tab === 'slots' && isset($filters['q']), fn ($q) => $q->where('label', Sql::ilike(), $like))
            ->orderBy('branch_id')->orderBy('starts_at')->get();

        // students who still have classes in a room, for the warning before it is switched off
        $booked = DB::table('enrollment_items as ei')->join('enrollments as e', 'e.id', '=', 'ei.enrollment_id')->whereIn('ei.room_id', $rooms->pluck('id'))
            ->whereIn('ei.status', ['planned', 'running'])->where('ei.ends_on', '>=', now()->toDateString())
            ->groupBy('ei.room_id')->selectRaw('ei.room_id, count(distinct e.student_id) as n')->pluck('n', 'room_id');

        return Inertia::render('Catalog/Rooms/Index', [
            'rooms' => $rooms->map(fn (Room $r) => ['id' => $r->id, 'name' => $r->name, 'kind' => $r->kind->value, 'capacity' => $r->capacity, 'equipment_notes' => $r->equipment_notes, 'is_active' => $r->is_active, 'booked' => (int) ($booked[$r->id] ?? 0),
                'branch' => $r->branch?->only(['id', 'name', 'code'])]),
            'slots' => $slots->map(fn (TimeSlot $s) => ['id' => $s->id, 'label' => $s->label, 'starts_at' => substr((string) $s->starts_at, 0, 5), 'ends_at' => substr((string) $s->ends_at, 0, 5),
                'sort' => $s->sort, 'is_active' => $s->is_active, 'branch' => $s->branch?->only(['id', 'name', 'code'])]),
            'kinds' => RoomKind::values(),
            'categories' => CourseCategory::values(),
            'rules' => (object) app(RoomRules::class)->all(),
            'branch_ready' => $this->tenant()->branchId() !== null,
            'filters' => (object) $filters,
            'tab' => $tab,
            'can' => ['manage' => $request->user()->can('catalog.manage')],
        ]);
    }

    public function saveRules(RoomRulesRequest $request, RoomRules $rules, AuditLogger $audit): RedirectResponse
    {
        $rules->replace($request->rulesByCategory());
        $audit->log('room_rules.saved', null, ['rules' => $request->rulesByCategory()]);

        return back()->with('success', __('Room rules saved.'));
    }

    public function storeRoom(RoomRequest $request, AuditLogger $audit): RedirectResponse
    {
        $this->requireBranch();
        $room = new Room;
        $room->fill($request->validated() + ['is_active' => true])->save();
        $audit->log('room.created', $room, $request->validated());

        return back()->with('success', __('Room added.'));
    }

    public function updateRoom(RoomRequest $request, Room $room, AuditLogger $audit): RedirectResponse
    {
        $old = $room->only(['name', 'kind', 'capacity', 'equipment_notes', 'is_active']);
        $room->fill($request->validated())->save();
        $audit->log('room.updated', $room, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Room saved.'));
    }

    public function roomStatus(Request $request, Room $room, AuditLogger $audit): RedirectResponse
    {
        return $this->setActive($request, $room, 'room', $audit);
    }

    public function storeSlot(TimeSlotRequest $request, AuditLogger $audit): RedirectResponse
    {
        $this->requireBranch();
        $slot = new TimeSlot;
        $this->guardOverlap(fn () => $slot->fill($request->validated() + ['sort' => 0, 'is_active' => true])->save());
        $audit->log('time_slot.created', $slot, $request->validated());

        return back()->with('success', __('Time slot added.'));
    }

    public function updateSlot(TimeSlotRequest $request, TimeSlot $slot, AuditLogger $audit): RedirectResponse
    {
        $old = $slot->only(['label', 'starts_at', 'ends_at', 'is_active']);
        $this->guardOverlap(function () use ($request, $slot, $old) {
            $slot->fill($request->validated());
            $moved = substr((string) $old['starts_at'], 0, 5) !== substr((string) $slot->starts_at, 0, 5) || substr((string) $old['ends_at'], 0, 5) !== substr((string) $slot->ends_at, 0, 5);
            if ($moved || ($old['is_active'] && ! $slot->is_active)) {
                $this->refuseSlotInUse($slot, (string) $old['label']);
            }
            $slot->save();
        });
        $audit->log('time_slot.updated', $slot, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Time slot saved.'));
    }

    public function slotStatus(Request $request, TimeSlot $slot, AuditLogger $audit): RedirectResponse
    {
        return $this->guardOverlap(function () use ($request, $slot, $audit) {
            if ($request->has('is_active') && ! $request->boolean('is_active') && $slot->is_active) {
                $this->refuseSlotInUse($slot, (string) $slot->label);
            }

            return $this->setActive($request, $slot, 'time_slot', $audit);
        });
    }

    /** Booked students keep their hours: a slot of planned or running classes is not switched off or moved to another time. */
    private function refuseSlotInUse(TimeSlot $slot, string $label): void
    {
        app(CapacityService::class)->lockRooms($slot->branch_id); // a booking in progress commits first and is counted
        $n = EnrollmentItem::query()->occupying()->whereRaw(ItemSlots::covers('enrollment_items', '?'), [$slot->id])->count();
        if ($n > 0) {
            throw new RuleViolation('slot_in_use', __(':n planned or running courses of students use the :slot slot. Move or finish them first; until then it cannot be switched off or get another time.', [
                'n' => $n, 'slot' => $label]), ['count' => $n]);
        }
    }

    private function guardOverlap(callable $write): mixed
    {
        try {
            return DB::transaction($write);
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new RuleViolation('slot_overlap', __('This time overlaps another active slot of the branch. Slots of one branch cannot overlap.'));
            }
            throw $e;
        }
    }
}
