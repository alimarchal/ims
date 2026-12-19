<?php

namespace App\Console\Commands\Billing;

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
            $completed = DB::table('enrollments')->where('status', 'active')
                ->whereNotExists(fn ($q) => $q->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->whereIn('i.status', ['planned', 'running']))
                ->whereExists(fn ($q) => $q->from('enrollment_items as i')->whereColumn('i.enrollment_id', 'enrollments.id')->where('i.status', 'done'))
                ->update(['status' => 'completed', 'updated_at' => now()]);

            return [$started, $done, $completed];
        }));

        $this->info("Started {$started}, finished {$done} course run(s); completed {$completed} enrolment(s).");

        return self::SUCCESS;
    }
}
