<?php

namespace App\Services\Reports\Definitions;

use App\Services\Enrollment\ItemSlots;
use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use Illuminate\Database\Query\Builder;

/** Teacher / room / slot occupancy against room capacity. A student counts in every hour attended, once in the total. */
class SlotOccupancyReport extends Report
{
    public function key(): string
    {
        return 'occupancy';
    }

    public function title(): array
    {
        return ['en' => 'Teacher and slot occupancy', 'ur' => 'استاد اور سلاٹ کی بھرائی'];
    }

    public function description(): array
    {
        return ['en' => 'Seats used against room capacity per teacher, room and slot.', 'ur' => 'استاد، کمرے اور سلاٹ کے لحاظ سے نشستیں۔'];
    }

    public function icon(): string
    {
        return 'rooms';
    }

    public function defaultSort(): string
    {
        return 'teacher';
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'teacher', 'label' => ['en' => 'Teacher', 'ur' => 'استاد'], 'type' => 'text'],
            ['key' => 'room', 'label' => ['en' => 'Room', 'ur' => 'کمرہ'], 'type' => 'text'],
            ['key' => 'slot', 'label' => ['en' => 'Time slot', 'ur' => 'وقت'], 'type' => 'text'],
            ['key' => 'branch', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'type' => 'text'],
            ['key' => 'students', 'label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'type' => 'number', 'align' => 'end', 'total' => true],
            ['key' => 'capacity', 'label' => ['en' => 'Capacity', 'ur' => 'گنجائش'], 'type' => 'number', 'align' => 'end'],
            ['key' => 'occupancy', 'label' => ['en' => 'Occupancy', 'ur' => 'بھرائی'], 'type' => 'percent', 'align' => 'end'],
        ];
    }

    public function filters(ReportContext $c): array
    {
        $teachers = $c->q('enrollments as e')->join('users as u', 'u.id', '=', 'e.teacher_id')->whereNotNull('e.teacher_id')->distinct()->orderBy('u.name')->limit(100)->get(['u.id', 'u.name'])
            ->map(fn ($u) => ['value' => (string) $u->id, 'label' => $u->name])->all();

        return [
            ['key' => 'as_of', 'type' => 'text', 'label' => ['en' => 'On date (YYYY-MM-DD)', 'ur' => 'تاریخ']],
            ...($teachers ? [['key' => 'teacher', 'type' => 'select', 'label' => ['en' => 'Teacher', 'ur' => 'استاد'], 'options' => $teachers]] : []),
            ...$this->branchFilter($c),
        ];
    }

    public function ownTotals(ReportContext $c): array
    {
        return ['students' => $this->runs($c)->distinct()->count('e.student_id')];
    }

    /** One row per course run and hour of the day. */
    private function runs(ReportContext $c): Builder
    {
        $d = $c->date('as_of')->toDateString();
        $q = $c->q('enrollments as e')->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')->join('branches as b', 'b.id', '=', 'e.branch_id')
            ->leftJoin('users as u', fn ($j) => $j->on('u.company_id', '=', 'e.company_id')->whereRaw('u.id = coalesce(ei.teacher_id, e.teacher_id)'))
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')
            ->leftJoin('time_slots as ts', fn ($j) => $j->on('ts.branch_id', '=', 'e.branch_id')->whereRaw(ItemSlots::covers()))
            ->where('ei.company_id', $c->scope()->companyId)->whereIn('ei.status', ['planned', 'running'])->whereRaw('?::date between ei.starts_on and ei.ends_on', [$d]);

        if ($t = $c->filter('teacher')) {
            $q->whereRaw('coalesce(ei.teacher_id, e.teacher_id) = ?', [(int) $t]);
        }

        return $q;
    }

    public function query(ReportContext $c): Builder
    {
        return $this->runs($c)->selectRaw(
            "coalesce(u.id::text, '-') || '|' || coalesce(r.id::text, '-') || '|' || coalesce(ts.id::text, '-') as row_key, coalesce(u.name, '-') as teacher, coalesce(r.name, '-') as room, coalesce(ts.label, '-') as slot,
             b.name as branch, count(distinct e.student_id) as students, coalesce(max(r.capacity), 0) as capacity,
             case when coalesce(max(r.capacity), 0) = 0 then 0 else round(100.0 * count(distinct e.student_id) / max(r.capacity)) end as occupancy",
        )->groupBy('u.id', 'u.name', 'r.id', 'r.name', 'ts.id', 'ts.label', 'b.id', 'b.name');
    }
}
