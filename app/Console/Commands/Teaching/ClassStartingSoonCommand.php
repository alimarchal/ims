<?php

namespace App\Console\Commands\Teaching;

use App\Models\Branch;
use App\Notifications\ImsNotification;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Enrollment\ItemSlots;
use App\Services\Teaching\TeacherNotifier;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * "Class starts soon": every few minutes, teachers whose class (a running course run) starts within --minutes get one
 * notification per class and day (dedupe key). A run with hours apart (09:00 and 12:00) starts twice; back-to-back hours are one start. Holidays and weekly off days are skipped.
 */
class ClassStartingSoonCommand extends Command
{
    protected $signature = 'ims:teachers:class-soon {--minutes=15 : Look-ahead window} {--at= : Pretend the time is this (Y-m-d H:i)}';

    protected $description = 'Notify teachers a few minutes before their class starts.';

    public function handle(CurrentTenant $tenant, TeacherNotifier $notifier): int
    {
        $now = $this->option('at') ? CarbonImmutable::parse((string) $this->option('at')) : CarbonImmutable::now();
        $until = $now->addMinutes(max(1, (int) $this->option('minutes')));
        $date = $now->toDateString();
        $sent = 0;
        $branches = $tenant->withoutTenancy(fn () => Branch::query()->where('is_active', true)->get(['id', 'company_id', 'name']));

        foreach ($branches as $b) {
            try {
                if (! WorkingCalendar::for($b->company_id, $b->id)->isWorkingDay($now)) {
                    continue;
                }
                $rows = $tenant->withoutTenancy(fn () => DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')
                    ->join('time_slots as ts', fn ($j) => $j->on('ts.branch_id', '=', 'e.branch_id')->whereRaw(ItemSlots::covers('i')))->join('courses as c', 'c.id', '=', 'i.course_id')->leftJoin('rooms as r', 'r.id', '=', 'i.room_id')
                    ->join('enrollment_item_teacher_links as l', 'l.enrollment_item_id', '=', 'i.id')
                    ->where('e.company_id', $b->company_id)->where('e.branch_id', $b->id)->where('e.status', 'active')->where('i.status', 'running')
                    ->where('i.starts_on', '<=', $date)->where('i.ends_on', '>=', $date)
                    ->where('ts.starts_at', '>', $now->format('H:i:s'))->where('ts.starts_at', '<=', $until->format('H:i:s'))
                    ->whereRaw('not exists (select 1 from time_slots p where p.branch_id = ts.branch_id and p.ends_at = ts.starts_at and '.ItemSlots::covers('i', 'p.id').')')
                    ->groupBy('l.teacher_id', 'ts.id', 'ts.starts_at', 'c.name', 'r.name')
                    ->get(['l.teacher_id', 'ts.id as slot_id', DB::raw(Sql::hourMinute('ts.starts_at').' as at'), 'c.name as course', 'r.name as room', DB::raw('count(distinct e.student_id) as students')]));

                foreach ($rows as $r) {
                    $sent += $tenant->runAs($b->company_id, $b->id, fn () => $notifier->send([(int) $r->teacher_id], $b->company_id, $b->id, new ImsNotification('info',
                        ['en' => 'Class starts soon', 'ur' => 'کلاس جلد شروع ہو رہی ہے'],
                        ['en' => "{$r->course} at {$r->at}".($r->room ? " in {$r->room}" : '')." ({$r->students} students).", 'ur' => "{$r->course} {$r->at} بجے".($r->room ? "، {$r->room}" : '')." ({$r->students} طلبہ)۔"],
                        '/teaching', 'schedule', $b->company_id, $b->id, 'soon:'.$r->teacher_id.':'.$r->slot_id.':'.md5($r->course).':'.$date)));
                }
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info("Class reminders: {$sent} sent.");

        return self::SUCCESS;
    }
}
