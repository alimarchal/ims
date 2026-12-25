<?php

namespace App\Services\Reporting\Builder;

use App\Enums\PaymentMethod;
use App\Services\Dashboard\DashboardScope;
use App\Services\Enrollment\ItemSlots;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;
use Illuminate\Support\Facades\DB;

/**
 * The custom report builder's whitelist: each data source is ONE base query reached only through DashboardScope (company + the
 * viewer's branches) and a fixed list of fields. A field's SQL is written here, never by the user: the user picks field KEYS, and
 * filter values are always bound parameters. Adding a source / field = adding an entry below (docs/guides/reports.md).
 *
 * Field: label [en, ur], sql (expression over the base aliases), type text|number|money|date|enum|bool, options (enum values).
 */
final class Sources
{
    public const KEYS = ['students', 'enrollments', 'invoices', 'payments', 'classes', 'attendance', 'teachers'];

    /** @return array{en: string, ur: string} */
    public static function label(string $source): array
    {
        return match ($source) {
            'students' => ['en' => 'Students', 'ur' => 'طلبہ'],
            'enrollments' => ['en' => 'Enrolments', 'ur' => 'داخلے'],
            'invoices' => ['en' => 'Invoices (fees)', 'ur' => 'انوائسز (فیس)'],
            'payments' => ['en' => 'Payments received', 'ur' => 'وصول شدہ ادائیگیاں'],
            'classes' => ['en' => 'Classes (course runs)', 'ur' => 'کلاسز (کورس)'],
            'attendance' => ['en' => 'Attendance', 'ur' => 'حاضری'],
            'teachers' => ['en' => 'Teachers', 'ur' => 'اساتذہ'],
            default => ['en' => $source, 'ur' => $source],
        };
    }

    /** @return array<string, array<string, mixed>> */
    public static function fields(string $source): array
    {
        $student = [
            'student' => self::f('Student', 'طالب علم', "s.first_name || ' ' || coalesce(s.last_name, '')"),
            'admission_no' => self::f('Admission no.', 'داخلہ نمبر', 's.admission_no'),
            'branch' => self::f('Branch', 'برانچ', 'b.name'),
        ];

        return match ($source) {
            'students' => $student + [
                'gender' => self::f('Gender', 'جنس', 's.gender', 'enum', ['male', 'female', 'other']),
                'dob' => self::f('Date of birth', 'تاریخ پیدائش', 's.dob', 'date'),
                'age' => self::f('Age', 'عمر', Sql::int(Sql::age('current_date', 's.dob')), 'number'),
                'status' => self::f('Status', 'حالت', 'st.label_en'),
                'admitted_on' => self::f('Admitted on', 'تاریخ داخلہ', 's.admitted_on', 'date'),
                'referral' => self::f('Heard about us', 'ذریعہ', 'ref.label_en'),
                'phone' => self::f('Mobile', 'موبائل', "(select cp.value from contact_points cp where cp.company_id = s.company_id and cp.student_id = s.id and cp.kind = 'mobile' and cp.is_active order by cp.is_primary desc limit 1)"),
                'enrolments' => self::f('Enrolments', 'داخلے', '(select count(*) from enrollments e2 where e2.company_id = s.company_id and e2.student_id = s.id)', 'number'),
                'balance' => self::f('Fee balance', 'بقایا فیس', "(select coalesce(sum(i2.balance), 0) from invoices i2 where i2.company_id = s.company_id and i2.student_id = s.id and i2.status in ('issued', 'partial'))", 'money'),
            ],
            'enrollments' => $student + [
                'program' => self::f('Programme', 'پروگرام', 'p.name'),
                'pace' => self::f('Pace', 'رفتار', 'pp.name'),
                'enrolled_on' => self::f('Enrolled on', 'تاریخ داخلہ', 'e.enrolled_on', 'date'),
                'joining_date' => self::f('Joining date', 'آغاز', 'e.joining_date', 'date'),
                'status' => self::f('Status', 'حالت', 'e.status', 'enum', ['active', 'completed', 'dropped', 'frozen', 'transferred', 'inactive']),
                'teacher' => self::f('Teacher', 'استاد', 't.name'),
                'fees' => self::f('Fees', 'فیس', "(select coalesce(sum(i2.total), 0) from invoices i2 where i2.company_id = e.company_id and i2.enrollment_id = e.id and i2.status <> 'void')", 'money'),
                'paid' => self::f('Paid', 'ادا شدہ', "(select coalesce(sum(i2.paid_amount), 0) from invoices i2 where i2.company_id = e.company_id and i2.enrollment_id = e.id and i2.status <> 'void')", 'money'),
                'balance' => self::f('Balance', 'بقایا', "(select coalesce(sum(i2.balance), 0) from invoices i2 where i2.company_id = e.company_id and i2.enrollment_id = e.id and i2.status in ('issued', 'partial'))", 'money'),
            ],
            'invoices' => $student + [
                'number' => self::f('Invoice', 'انوائس', 'i.number'),
                'program' => self::f('Programme', 'پروگرام', 'p.name'),
                'issue_date' => self::f('Issue date', 'تاریخ اجراء', 'i.issue_date', 'date'),
                'due_date' => self::f('Due date', 'مقررہ تاریخ', 'i.due_date', 'date'),
                'status' => self::f('Status', 'حالت', 'i.status', 'enum', ['scheduled', 'issued', 'partial', 'paid', 'void']),
                'total' => self::f('Total', 'کل', 'i.total', 'money'),
                'discount' => self::f('Discount', 'رعایت', 'i.discount_total', 'money'),
                'fine' => self::f('Fine', 'جرمانہ', 'i.fine_total', 'money'),
                'paid' => self::f('Paid', 'ادا شدہ', 'i.paid_amount', 'money'),
                'balance' => self::f('Balance', 'بقایا', "case when i.status = 'void' then 0 else i.balance end", 'money'),
                'days_overdue' => self::f('Days overdue', 'تاخیر کے دن', "case when i.balance > 0 and i.status in ('issued', 'partial') then greatest(0, ".Sql::daysBetween('i.due_date', 'current_date').') else 0 end', 'number'),
            ],
            'payments' => $student + [
                'number' => self::f('Receipt', 'رسید', 'pay.number'),
                'received_on' => self::f('Received on', 'تاریخ وصولی', 'pay.received_on', 'date'),
                'method' => self::f('Method', 'طریقہ', 'pay.method', 'enum', ['cash', 'bank', 'cheque', 'jazzcash', 'easypaisa', 'card']),
                'amount' => self::f('Amount', 'رقم', 'pay.amount', 'money'),
                'status' => self::f('Status', 'حالت', 'pay.status', 'enum', ['posted', 'void']),
                'received_by' => self::f('Received by', 'وصول کنندہ', 'u.name'),
                'reference' => self::f('Reference', 'حوالہ', 'pay.reference'),
            ],
            'classes' => $student + [
                'program' => self::f('Programme', 'پروگرام', 'p.name'),
                'course' => self::f('Course', 'کورس', 'co.name'),
                'sequence' => self::f('Course no.', 'کورس نمبر', 'ei.sequence', 'number'),
                'starts_on' => self::f('Starts', 'آغاز', 'ei.starts_on', 'date'),
                'ends_on' => self::f('Ends', 'اختتام', 'ei.ends_on', 'date'),
                'status' => self::f('Status', 'حالت', 'ei.status', 'enum', ['planned', 'running', 'done', 'skipped']),
                'time' => self::f('Time', 'وقت', self::hours()),
                'hours' => self::f('Hours a day', 'روزانہ گھنٹے', 'ei.slot_count', 'number'),
                'room' => self::f('Class / lab', 'کلاس / لیب', 'r.name'),
                'room_kind' => self::f('Room type', 'کمرے کی قسم', 'r.kind', 'enum', ['lab', 'classroom', 'workshop', 'seminar']),
                'teacher' => self::f('Teacher', 'استاد', 't.name'),
                'attendance_pct' => self::f('Attendance %', 'حاضری %', "(select round(100.0 * count(case when a2.status in ('present', 'late') then 1 end) / nullif(count(*), 0), 1) from attendance a2 where a2.enrollment_item_id = ei.id)", 'number'),
            ],
            'attendance' => $student + [
                'date' => self::f('Date', 'تاریخ', 'a.date', 'date'),
                'status' => self::f('Status', 'حالت', 'a.status', 'enum', ['present', 'absent', 'late', 'leave']),
                'present' => self::f('Present (1/0)', 'حاضر (1/0)', "case when a.status in ('present', 'late') then 1 else 0 end", 'number'),
                'program' => self::f('Programme', 'پروگرام', 'p.name'),
                'course' => self::f('Course', 'کورس', 'co.name'),
                'time' => self::f('Time', 'وقت', self::hours()),
                'teacher' => self::f('Teacher', 'استاد', 't.name'),
            ],
            'teachers' => [
                'teacher' => self::f('Teacher', 'استاد', 'u.name'),
                'email' => self::f('E-mail', 'ای میل', 'u.email'),
                'classes_now' => self::f('Classes running', 'جاری کلاسز', "(select count(*) from enrollment_item_teacher_links l join enrollment_items x on x.id = l.enrollment_item_id join enrollments y on y.id = x.enrollment_id where l.company_id = u.company_id and l.teacher_id = u.id and x.status = 'running' and y.branch_id in (__BRANCHES__))", 'number'),
                'classes_planned' => self::f('Classes planned', 'آنے والی کلاسز', "(select count(*) from enrollment_item_teacher_links l join enrollment_items x on x.id = l.enrollment_item_id join enrollments y on y.id = x.enrollment_id where l.company_id = u.company_id and l.teacher_id = u.id and x.status = 'planned' and y.branch_id in (__BRANCHES__))", 'number'),
                'students_now' => self::f('Students now', 'موجودہ طلبہ', "(select count(distinct y.student_id) from enrollment_item_teacher_links l join enrollment_items x on x.id = l.enrollment_item_id join enrollments y on y.id = x.enrollment_id where l.company_id = u.company_id and l.teacher_id = u.id and x.status = 'running' and y.branch_id in (__BRANCHES__))", 'number'),
                'courses' => self::f('Courses taught', 'پڑھائے گئے کورس', '(select count(distinct x.course_id) from enrollment_item_teacher_links l join enrollment_items x on x.id = l.enrollment_item_id join enrollments y on y.id = x.enrollment_id where l.company_id = u.company_id and l.teacher_id = u.id and y.branch_id in (__BRANCHES__))', 'number'),
            ],
            default => [],
        };
    }

    /** The base query of a source, already confined to the viewer's company and branches. */
    public static function base(string $source, DashboardScope $scope): Builder
    {
        $withStudent = fn (Builder $q, string $col, string $branchCol) => $q->join('students as s', 's.id', '=', $col)->join('branches as b', 'b.id', '=', $branchCol);

        return match ($source) {
            'students' => $scope->q('students as s')->whereNull('s.deleted_at')->join('branches as b', 'b.id', '=', 's.branch_id')
                ->join('student_statuses as st', 'st.id', '=', 's.status_id')->leftJoin('lookups as ref', 'ref.id', '=', 's.referral_source_id'),
            'enrollments' => $withStudent($scope->q('enrollments as e'), 'e.student_id', 'e.branch_id')
                ->join('programs as p', 'p.id', '=', 'e.program_id')->leftJoin('pace_plans as pp', 'pp.id', '=', 'e.pace_plan_id')->leftJoin('users as t', 't.id', '=', 'e.teacher_id'),
            'invoices' => $withStudent($scope->q('invoices as i'), 'i.student_id', 'i.branch_id')
                ->leftJoin('enrollments as e', 'e.id', '=', 'i.enrollment_id')->leftJoin('programs as p', 'p.id', '=', 'e.program_id'),
            'payments' => $withStudent($scope->q('payments as pay')->where('pay.method', '<>', PaymentMethod::Transfer->value), 'pay.student_id', 'pay.branch_id')->leftJoin('users as u', 'u.id', '=', 'pay.received_by'),
            'classes' => self::items($withStudent($scope->q('enrollments as e'), 'e.student_id', 'e.branch_id')),
            'attendance' => self::items($withStudent($scope->q('enrollments as e'), 'e.student_id', 'e.branch_id'))->join('attendance as a', 'a.enrollment_item_id', '=', 'ei.id'),
            'teachers' => $scope->c('users as u')->whereExists(fn ($w) => $w->selectRaw('1')->from('enrollment_item_teacher_links as l')
                ->join('enrollment_items as x', 'x.id', '=', 'l.enrollment_item_id')->join('enrollments as y', 'y.id', '=', 'x.enrollment_id')
                ->whereColumn('l.teacher_id', 'u.id')->whereIn('y.branch_id', self::branchIds($scope))),
            default => throw new \InvalidArgumentException('Unknown source'),
        };
    }

    /** SQL of a field for a scope (teacher counts are confined to the scope's branches). */
    public static function sql(string $source, string $field, DashboardScope $scope): string
    {
        $sql = self::fields($source)[$field]['sql'];
        if (str_contains($sql, '__BRANCHES__')) {
            // uuids from the scope, validated as uuids: safe to inline (the expression is reused in select / group / order)
            $ids = array_values(array_filter(self::branchIds($scope), fn ($id) => preg_match('/^[0-9a-f-]{36}$/i', $id) === 1));
            $sql = str_replace('__BRANCHES__', $ids === [] ? 'NULL' : implode(', ', array_map(fn ($id) => "'$id'", $ids)), $sql);
        }

        return $sql;
    }

    /** @return list<string> */
    private static function branchIds(DashboardScope $scope): array
    {
        return $scope->branchId !== null ? [$scope->branchId] : $scope->branchIds;
    }

    /** Every hour of the run as one text ("09:00, 12:00"), so that a run stays one row and its amounts count once. */
    private static function hours(): string
    {
        return '(select '.Sql::join(Sql::hourMinute('ts.starts_at'), order: 'ts.starts_at').' from time_slots ts where ts.company_id = e.company_id and ts.branch_id = e.branch_id and '.ItemSlots::covers().')';
    }

    private static function items(Builder $q): Builder
    {
        return $q->join('programs as p', 'p.id', '=', 'e.program_id')->join('enrollment_items as ei', 'ei.enrollment_id', '=', 'e.id')
            ->join('courses as co', 'co.id', '=', 'ei.course_id')
            ->leftJoin('rooms as r', 'r.id', '=', 'ei.room_id')->leftJoin('users as t', 't.id', '=', DB::raw('coalesce(ei.teacher_id, e.teacher_id)'));
    }

    /** @param list<string>|null $options @return array<string, mixed> */
    private static function f(string $en, string $ur, string $sql, string $type = 'text', ?array $options = null): array
    {
        return ['label' => ['en' => $en, 'ur' => $ur], 'sql' => $sql, 'type' => $type] + ($options ? ['options' => $options] : []);
    }
}
