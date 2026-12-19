<?php

namespace App\Console\Commands\Teaching;

use App\Models\Branch;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Teaching\TeacherNotifier;
use App\Services\Teaching\TeacherWorkload;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

/**
 * Daily teacher reminder: one notification per teacher and branch when marks are missing, today's attendance is not
 * marked or a failed student needs a retake. Dedupe key per teacher, branch and day: safe to run twice.
 */
class RemindTeachersCommand extends Command
{
    protected $signature = 'ims:teachers:remind {--date= : As of this date (default today)}';

    protected $description = 'Remind teachers of pending marks, unmarked attendance and retakes (in-app notification).';

    public function handle(CurrentTenant $tenant, TeacherWorkload $work, TeacherNotifier $notifier): int
    {
        $date = CarbonImmutable::parse($this->option('date') ?: 'today');
        $sent = 0;
        $pairs = $tenant->withoutTenancy(fn () => DB::table('users as u')->join('model_has_roles as mr', fn ($j) => $j->on('mr.model_id', '=', 'u.id')->where('mr.model_type', (new User)->getMorphClass()))
            ->join('roles as r', 'r.id', '=', 'mr.role_id')->join('branch_user as bu', 'bu.user_id', '=', 'u.id')
            ->where('r.name', 'teacher')->where('u.is_active', true)->whereNotNull('u.company_id')
            ->distinct()->get(['u.id', 'u.company_id', 'bu.branch_id']));

        foreach ($pairs as $p) {
            try {
                $sent += (int) $tenant->runAs($p->company_id, $p->branch_id, function () use ($p, $date, $work, $notifier) {
                    $teacher = User::query()->find($p->id);
                    if ($teacher === null || ! $teacher->can('teaching.portal')) {
                        return 0;
                    }
                    $c = $work->pending($teacher, $date)['counts'];
                    if ($c['marks'] + $c['attendance'] + $c['retake'] === 0) {
                        return 0;
                    }
                    $branch = Branch::query()->find($p->branch_id);
                    $parts = array_filter([
                        $c['attendance'] ? "{$c['attendance']} attendance not marked today" : null,
                        $c['marks'] ? "{$c['marks']} marks to enter" : null,
                        $c['retake'] ? "{$c['retake']} retakes" : null,
                    ]);
                    $partsUr = array_filter([
                        $c['attendance'] ? "{$c['attendance']} حاضری باقی" : null,
                        $c['marks'] ? "{$c['marks']} نمبر باقی" : null,
                        $c['retake'] ? "{$c['retake']} دوبارہ امتحان" : null,
                    ]);

                    return $notifier->send([$teacher->id], $p->company_id, $p->branch_id, new ImsNotification('warning',
                        ['en' => 'Pending class work', 'ur' => 'کلاس کا باقی کام'],
                        ['en' => implode(', ', $parts).($branch ? " ({$branch->name})." : '.'), 'ur' => implode('، ', $partsUr).'۔'],
                        '/teaching', 'tasks', $p->company_id, $p->branch_id, 'pending:'.$p->id.':'.$p->branch_id.':'.$date->toDateString()));
                });
            } catch (\Throwable $e) {
                report($e);
            }
        }

        $this->info("Teacher reminders: {$sent} sent.");

        return self::SUCCESS;
    }
}
