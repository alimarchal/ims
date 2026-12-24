<?php

namespace App\Services\Teaching;

use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Notifications\NotificationDigest;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Teacher notifications (in-app, real time, with the level's sound): new student assigned, student left / returned,
 * holiday shifts, the daily "pending work" reminder and "class starts soon". Every notification has a dedupe key, so a
 * replayed event or a second run of a scheduled command never repeats an alert. Failures never reach the caller.
 */
final class TeacherNotifier
{
    public function __construct(private readonly Notifier $notifier, private readonly CurrentTenant $tenant, private readonly NotificationDigest $digest) {}

    /** A teacher became lead or co-teacher of a course run. */
    public function assigned(string $companyId, string $itemId, int $teacherId): void
    {
        Notifier::safely(function () use ($companyId, $itemId, $teacherId) {
            $r = DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')->join('students as s', 's.id', '=', 'e.student_id')
                ->join('courses as c', 'c.id', '=', 'i.course_id')->leftJoin('time_slots as ts', 'ts.id', '=', 'i.slot_id')
                ->where('i.company_id', $companyId)->where('i.id', $itemId)
                ->first(['e.branch_id', 's.first_name', 's.last_name', 'c.name as course', 'ts.label as slot', 'i.starts_on']);
            if ($r === null) {
                return;
            }
            $who = trim($r->first_name.' '.($r->last_name ?? ''));
            $when = CarbonImmutable::parse($r->starts_on)->format('d M');
            $this->send([$teacherId], $companyId, $r->branch_id, new ImsNotification('info',
                ['en' => 'New student in your class', 'ur' => 'آپ کی کلاس میں نیا طالب علم'],
                ['en' => "{$who} joins {$r->course}".($r->slot ? " ({$r->slot})" : '')." from {$when}.", 'ur' => "{$who} {$when} سے {$r->course} میں شامل ہوں گے۔"],
                '/teaching', 'students', $companyId, $r->branch_id, "assigned:{$itemId}:{$teacherId}"));
        });
    }

    /** A student of the teacher's class left (frozen / inactive / dropped / completed early) or came back. */
    public function lifecycle(string $companyId, string $branchId, string $studentId, string $enrollmentId, string $action, array $itemIds, string $stamp): void
    {
        Notifier::safely(function () use ($companyId, $branchId, $studentId, $enrollmentId, $action, $itemIds, $stamp) {
            $ids = $itemIds !== [] ? $itemIds : DB::table('enrollment_items')->where('company_id', $companyId)->where('enrollment_id', $enrollmentId)->pluck('id')->all();
            $teachers = TeacherWorkload::teachersOfItems($ids, $companyId)->map(fn ($t) => (int) $t)->all();
            $s = DB::table('students')->where('company_id', $companyId)->where('id', $studentId)->first(['first_name', 'last_name']);
            if ($teachers === [] || $s === null) {
                return;
            }
            $who = trim($s->first_name.' '.($s->last_name ?? ''));
            [$level, $en, $ur, $ben, $bur] = match ($action) {
                'rejoin' => ['success', 'Student returned', 'طالب علم واپس آ گیا', "{$who} re-joined your class.", "{$who} دوبارہ آپ کی کلاس میں شامل ہو گئے۔"],
                'freeze' => ['warning', 'Student on break', 'طالب علم وقفے پر', "{$who} is frozen (on a break) and will not attend for now.", "{$who} کا داخلہ عارضی طور پر روکا گیا ہے۔"],
                'inactive' => ['warning', 'Student left', 'طالب علم چلا گیا', "{$who} stopped coming (inactive).", "{$who} نے آنا چھوڑ دیا ہے (غیر فعال)۔"],
                'drop' => ['warning', 'Student dropped', 'طالب علم نے کورس چھوڑ دیا', "{$who} dropped the course.", "{$who} نے کورس چھوڑ دیا ہے۔"],
                default => ['info', 'Course completed', 'کورس مکمل', "{$who}'s enrolment was completed.", "{$who} کا کورس مکمل ہو گیا۔"],
            };
            // several students of one teacher changed together (bulk action): one summary at the end of the request
            foreach ($teachers as $teacher) {
                $this->digest->add("teacher:{$teacher}:{$companyId}:{$branchId}:{$action}", $studentId,
                    new ImsNotification($level, ['en' => $en, 'ur' => $ur], ['en' => $ben, 'ur' => $bur],
                        '/students/'.$studentId, 'students', $companyId, $branchId, "lifecycle:{$enrollmentId}:{$action}:{$stamp}"),
                    fn (ImsNotification $n) => $this->send([$teacher], $companyId, $branchId, $n),
                    fn (int $n) => new ImsNotification($level, ['en' => 'Students of your classes changed', 'ur' => 'آپ کی کلاسوں کے طلبہ میں تبدیلی'],
                        ['en' => "{$n} students: {$en}.", 'ur' => "{$n} طلبہ: {$ur}۔"], '/teaching', 'students', $companyId, $branchId, "lifecycle:many:{$enrollmentId}:{$action}:{$stamp}"));
            }
        });
    }

    /** Holidays changed from $fromDate: every teacher with a live run there may see moved dates. */
    public function calendarChanged(string $companyId, ?string $branchId, string $fromDate): void
    {
        Notifier::safely(function () use ($companyId, $branchId, $fromDate) {
            $teachers = DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')
                ->join('enrollment_item_teacher_links as l', 'l.enrollment_item_id', '=', 'i.id')
                ->where('i.company_id', $companyId)->when($branchId !== null, fn ($q) => $q->where('e.branch_id', $branchId))
                ->whereIn('i.status', ['planned', 'running'])->where('i.ends_on', '>=', $fromDate)
                ->select('l.teacher_id', 'e.branch_id')->distinct()->get();
            $date = CarbonImmutable::parse($fromDate)->format('d M Y');
            foreach ($teachers->groupBy('branch_id') as $branch => $rows) {
                $this->send($rows->pluck('teacher_id')->map(fn ($t) => (int) $t)->all(), $companyId, (string) $branch, new ImsNotification('warning',
                    ['en' => 'Holiday change', 'ur' => 'چھٹیوں میں تبدیلی'],
                    ['en' => "The holiday calendar changed from {$date}. Class and exam dates after it may have moved: check My classes.", 'ur' => "{$date} سے چھٹیوں کا کیلنڈر بدل گیا ہے۔ کلاس اور امتحان کی تاریخیں دیکھ لیں۔"],
                    '/teaching', 'calendar', $companyId, (string) $branch, 'calendar:'.$fromDate.':'.now()->format('YmdHi')));
            }
        });
    }

    /** @param list<int> $teacherIds */
    public function send(array $teacherIds, string $companyId, ?string $branchId, ImsNotification $n): int
    {
        $ids = array_values(array_unique(array_filter($teacherIds)));
        if ($ids === []) {
            return 0;
        }
        $users = User::query()->forCompany($companyId)->whereIn('id', $ids)->where('is_active', true)->get()
            ->filter(fn (User $u) => $this->may($u, 'teaching.portal'));

        return $this->notifier->toUsers($users, $n);
    }

    private function may(User $u, string $permission): bool
    {
        try {
            return $u->hasPermissionTo($permission);
        } catch (\Throwable) {
            return false;
        }
    }
}
