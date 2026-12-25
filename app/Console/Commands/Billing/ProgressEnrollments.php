<?php

namespace App\Console\Commands\Billing;

use App\Models\Academic\Enrollment;
use App\Services\Lifecycle\LifecycleRecorder;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class ProgressEnrollments extends Command
{
    protected $signature = 'ims:enrollments:progress {--date= : As of this date (default today)}';

    protected $description = 'Move course runs planned -> running on their start day and running -> done after their end day; complete finished enrolments.';

    public function handle(CurrentTenant $tenant): int
    {
        $date = CarbonImmutable::parse($this->option('date') ?: 'today')->toDateString();

        [$started, $done, $completed] = $tenant->withoutTenancy(fn () => DB::transaction(function () use ($date) {
            $started = DB::table('enrollment_items')->where('status', 'planned')->where('starts_on', '<=', $date)->where('ends_on', '>=', $date)
                ->update(['status' => 'running', 'updated_at' => now()]);
            $done = DB::table('enrollment_items')->whereIn('status', ['planned', 'running'])->where('ends_on', '<', $date)
                ->update(['status' => 'done', 'updated_at' => now()]);
            $finished = DB::table('enrollments')->where('status', 'active')
                ->whereNotExists(fn ($q) => $q->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->whereIn('i.status', ['planned', 'running', 'paused']))
                ->whereExists(fn ($q) => $q->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->where('i.status', 'done'))
                ->lockForUpdate()->get(['id', 'company_id', 'branch_id', 'student_id']);
            $completed = $finished->isEmpty() ? 0 : DB::table('enrollments')->whereIn('id', $finished->pluck('id'))
                ->update(['status' => 'completed', 'status_changed_at' => now(), 'updated_at' => now()]);

            // student lifecycle: one history row per completed enrolment and the student status follows (graduated)
            foreach ($finished as $f) {
                app(CurrentTenant::class)->runAs($f->company_id, $f->branch_id, function () use ($f, $date) {
                    $e = Enrollment::query()->findOrFail($f->id);
                    $recorder = app(LifecycleRecorder::class);
                    $recorder->enrollmentEvent($e, 'completed', 'active', 'completed', $date, __('All courses finished'), ['source' => 'nightly']);
                    $recorder->syncStudent($e->student_id, __('All courses finished'));
                });
            }

            return [$started, $done, $completed];
        }, 3));

        $this->info("Started {$started}, finished {$done} course run(s); completed {$completed} enrolment(s).");

        return self::SUCCESS;
    }
}
