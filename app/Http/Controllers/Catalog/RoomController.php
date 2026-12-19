<?php

namespace App\Http\Controllers\Catalog;

use App\Enums\CourseCategory;
use App\Enums\RoomKind;
use App\Exceptions\RuleViolation;
use App\Http\Requests\Catalog\RoomRequest;
use App\Http\Requests\Catalog\RoomRulesRequest;
use App\Http\Requests\Catalog\TimeSlotRequest;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Services\Audit\AuditLogger;
use App\Services\Catalog\RoomRules;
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
        $rooms = Room::query()->with('branch:id,name,code')->orderBy('branch_id')->orderBy('name')->get();
        $slots = TimeSlot::query()->with('branch:id,name,code')->orderBy('branch_id')->orderBy('starts_at')->get();

        return Inertia::render('Catalog/Rooms/Index', [
            'rooms' => $rooms->map(fn (Room $r) => ['id' => $r->id, 'name' => $r->name, 'kind' => $r->kind->value, 'capacity' => $r->capacity, 'equipment_notes' => $r->equipment_notes, 'is_active' => $r->is_active,
                'branch' => $r->branch?->only(['id', 'name', 'code'])]),
            'slots' => $slots->map(fn (TimeSlot $s) => ['id' => $s->id, 'label' => $s->label, 'starts_at' => substr((string) $s->starts_at, 0, 5), 'ends_at' => substr((string) $s->ends_at, 0, 5),
                'sort' => $s->sort, 'is_active' => $s->is_active, 'branch' => $s->branch?->only(['id', 'name', 'code'])]),
            'kinds' => RoomKind::values(),
            'categories' => CourseCategory::values(),
            'rules' => (object) app(RoomRules::class)->all(),
            'branch_ready' => $this->tenant()->branchId() !== null,
            'tab' => $request->query('tab') === 'slots' ? 'slots' : 'rooms',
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

    public function destroyRoom(Room $room, AuditLogger $audit): RedirectResponse
    {
        $this->deleteOrExplain($room, 'room_in_use', __('This room has seats booked. Deactivate it instead.'));
        $audit->log('room.deleted', $room, ['name' => $room->name]);

        return back()->with('success', __('Room deleted.'));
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
        $this->guardOverlap(fn () => $slot->fill($request->validated())->save());
        $audit->log('time_slot.updated', $slot, ['old' => $old, 'new' => $request->validated()]);

        return back()->with('success', __('Time slot saved.'));
    }

    public function destroySlot(TimeSlot $slot, AuditLogger $audit): RedirectResponse
    {
        $this->deleteOrExplain($slot, 'slot_in_use', __('This time slot has seats booked. Deactivate it instead.'));
        $audit->log('time_slot.deleted', $slot, ['label' => $slot->label]);

        return back()->with('success', __('Time slot deleted.'));
    }

    private function guardOverlap(callable $write): void
    {
        try {
            DB::transaction($write);
        } catch (QueryException $e) {
            if (($e->errorInfo[0] ?? null) === '23P01') {
                throw new RuleViolation('slot_overlap', __('This time overlaps another active slot of the branch. Slots of one branch cannot overlap.'));
            }
            throw $e;
        }
    }
}
