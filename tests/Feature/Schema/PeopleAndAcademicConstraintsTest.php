<?php

namespace Tests\Feature\Schema;

use App\Models\Academic\Enrollment;
use App\Models\Academic\EnrollmentItem;
use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Models\Student\StudentStatusHistory;
use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(PeopleAndAcademicConstraintsTestHelpers::class);

test('cnic unique per company while present and not deleted', function () {
    $one = $this->institute('One');
    $two = $this->institute('Two');

    $this->as($one['company'], $one['branch'], function () use ($one) {
        $a = $this->student($one['company']->id, 'A-1', '8210112345671');
        $this->student($one['company']->id, 'A-2'); // NULL cnic: any number allowed
        $this->student($one['company']->id, 'A-3');
        $this->assertDbRejects('students_cnic_uq', fn () => $this->student($one['company']->id, 'A-4', '8210112345671'));
        $this->assertDbRejects('students_cnic_check', fn () => $this->student($one['company']->id, 'A-5', '8210-11234567'));
        $a->delete(); // soft delete frees the CNIC
        $this->student($one['company']->id, 'A-6', '8210112345671');
        $this->assertSame(1, Student::query()->where('cnic', '8210112345671')->count());
        $this->assertSame('82101-1234567-1', Student::query()->where('cnic', '8210112345671')->first()->cnic_formatted);
    });

    $this->as($two['company'], $two['branch'], function () use ($two) {
        $this->student($two['company']->id, 'B-1', '8210112345671'); // another company: allowed
        $this->assertSame(1, Student::query()->count(), 'tenant scope hides company one');
    });
});

test('capital letters, trailing spaces and rows of another company are refused by the database itself', function () {
    $one = $this->institute('One');
    $two = $this->institute('Two');
    $student = $this->as($two['company'], $two['branch'], fn () => $this->student($two['company']->id, 'B-1'));

    $lead = fn (array $a) => DB::table('leads')->insert($a + ['id' => (string) Str::uuid7(), 'company_id' => $one['company']->id, 'branch_id' => $one['branch']->id,
        'name' => 'Ali', 'phone' => '+923001234567', 'source' => 'phone', 'status' => 'new']);

    $lead([]);
    foreach (['Phone', 'PHONE', 'phone '] as $source) {
        $this->assertDbRejects('leads_source_check', fn () => $lead(['source' => $source]));
    }
    $this->assertDbRejects('leads_student_fk', fn () => $lead(['student_id' => $student->id]));
    $this->assertDbRejects('leads_student_fk', fn () => DB::table('leads')->update(['student_id' => $student->id]));
});

test('contact points are canonical single owner and opt ins match the kind', function () {
    $i = $this->institute();

    $this->as($i['company'], $i['branch'], function () use ($i) {
        $s = $this->student($i['company']->id, 'C-1');
        $this->assertSame('+923001234567', ContactPoint::normalizePhone('0300-1234567'));
        $this->assertSame('+923001234567', ContactPoint::normalizePhone('92 300 1234567'));

        $cp = new ContactPoint;
        $cp->forceFill(['student_id' => $s->id, 'kind' => 'mobile', 'value' => ContactPoint::normalizePhone('0300-1234567'),
            'is_primary' => true, 'whatsapp_opt_in' => true])->save();
        $this->assertSame('0300-1234567', $cp->display());

        $make = fn (array $a) => (new ContactPoint)->forceFill($a + ['student_id' => $s->id])->save();
        $this->assertDbRejects('contact_points_value_chk', fn () => $make(['kind' => 'mobile', 'value' => '0300-7654321']));
        $this->assertDbRejects('contact_points_value_chk', fn () => $make(['kind' => 'email', 'value' => 'Ali@Example.com']));
        $this->assertDbRejects('contact_points_phone_channels_chk', fn () => $make(['kind' => 'landline', 'value' => '+92582244876', 'whatsapp_opt_in' => true]));
        $this->assertDbRejects('contact_points_email_channel_chk', fn () => $make(['kind' => 'mobile', 'value' => '+923001111111', 'email_opt_in' => true]));
        $this->assertDbRejects('contact_points_student_value_uq', fn () => $make(['kind' => 'mobile', 'value' => '+923001234567']));
        $this->assertDbRejects('contact_points_student_primary_uq', fn () => $make(['kind' => 'mobile', 'value' => '+923009999999', 'is_primary' => true]));
        $this->assertDbRejects('contact_points_one_owner_chk', fn () => (new ContactPoint)->forceFill(['kind' => 'email', 'value' => 'x@y.pk'])->save());

        $make(['kind' => 'mobile', 'value' => '+923009999999', 'label' => 'Second SIM']);
        $make(['kind' => 'email', 'value' => 'ayesha@example.com', 'is_primary' => true, 'email_opt_in' => true]);
        $this->assertSame(3, $s->contactPoints()->count());
        $this->assertSame(1, Student::query()->search('0300 999')->count(), 'digit search finds the phone');
        $this->assertSame(1, Student::query()->search('esha qur')->count(), 'trigram name search');
    });
});

test('status history is append only and lookup types are enforced', function () {
    $i = $this->institute();
    $c = $i['company']->id;

    $this->as($i['company'], $i['branch'], function () use ($c) {
        $s = $this->student($c, 'H-1');
        $h = new StudentStatusHistory;
        $h->forceFill(['student_id' => $s->id, 'status_id' => $this->idOf('student_statuses', $c, 'active'), 'reason' => 'Admitted'])->save();
        $this->assertDbRejects('append_only', fn () => DB::table('student_status_history')->where('id', $h->id)->update(['reason' => 'x']));
        $this->assertDbRejects('append_only', fn () => DB::table('student_status_history')->where('id', $h->id)->delete());

        $walkIn = DB::table('lookups')->where('company_id', $c)->where('type', 'referral_source')->where('code', 'walk_in')->value('id');
        $this->assertDbRejects('lookup_type_mismatch', fn () => DB::table('students')->where('id', $s->id)->update(['admission_type_id' => $walkIn]));
        DB::table('students')->where('id', $s->id)->update(['referral_source_id' => $walkIn]);
    });
});

test('enrolment rules and capacity index query', function () {
    $i = $this->institute();
    $c = $i['company']->id;

    $this->as($i['company'], $i['branch'], function () use ($c, $i) {
        $s = $this->student($c, 'E-1');
        $e = new Enrollment;
        $e->forceFill(['student_id' => $s->id, 'program_id' => $this->idOf('programs', $c, 'CIT'), 'pace_plan_id' => $this->idOf('pace_plans', $c, 'regular'),
            'enrolled_on' => '2026-10-01', 'joining_date' => '2026-10-05'])->save();
        $this->assertFalse($e->priceLocked());

        $dup = fn () => (new Enrollment)->forceFill(['student_id' => $s->id, 'program_id' => $this->idOf('programs', $c, 'CIT'),
            'pace_plan_id' => $this->idOf('pace_plans', $c, 'regular'), 'enrolled_on' => '2026-10-02', 'joining_date' => '2026-10-05'])->save();
        $this->assertDbRejects('enrollments_one_open_uq', $dup);

        $room = DB::table('rooms')->where('company_id', $c)->where('branch_id', $i['branch']->id)->where('name', 'Lab 1')->first();
        $slot = DB::table('time_slots')->where('company_id', $c)->where('branch_id', $i['branch']->id)->orderBy('starts_at')->first();
        $item = fn (int $seq, string $from, string $to, array $extra = []) => (new EnrollmentItem)->forceFill($extra + ['enrollment_id' => $e->id,
            'course_id' => $this->idOf('courses', $c, 'WORD'), 'sequence' => $seq, 'room_id' => $room->id, 'slot_id' => $slot->id,
            'starts_on' => $from, 'ends_on' => $to])->save();
        $item(1, '2026-10-05', '2026-11-04');
        $this->assertDbRejects('enrollment_items_dates_chk', fn () => $item(2, '2026-11-10', '2026-11-01'));
        $this->assertDbRejects('enrollment_items_seat_chk', fn () => $item(3, '2026-11-10', '2026-11-20', ['slot_id' => null]));
        $this->assertDbRejects('enrollment_items_sequence_uq', function () use ($item) {
            $item(1, '2026-11-10', '2026-11-20');
            if (! Sql::isMySql()) {
                DB::statement('SET CONSTRAINTS enrollment_items_sequence_uq IMMEDIATE');
            }
        });

        $taken = EnrollmentItem::query()->occupying()->where('room_id', $room->id)->where('slot_id', $slot->id)
            ->overlapping('2026-11-01', '2026-11-30')->count();
        $this->assertSame(1, $taken);
        $this->assertSame(0, EnrollmentItem::query()->occupying()->where('room_id', $room->id)->overlapping('2026-11-05', '2026-11-30')->count());
    });
});

test('active time slots of a branch cannot overlap', function () {
    $i = $this->institute();
    $this->assertDbRejects('time_slots_no_overlap', fn () => DB::table('time_slots')->insert(['id' => (string) str()->uuid7(),
        'company_id' => $i['company']->id, 'branch_id' => $i['branch']->id, 'label' => 'Overlap', 'starts_at' => '09:30', 'ends_at' => '10:30']));
    // an inactive slot may overlap (kept for history)
    DB::table('time_slots')->insert(['id' => (string) str()->uuid7(), 'company_id' => $i['company']->id, 'branch_id' => $i['branch']->id,
        'label' => 'Old', 'starts_at' => '09:30', 'ends_at' => '10:30', 'is_active' => false]);
    $this->assertSame(11, DB::table('time_slots')->where('company_id', $i['company']->id)->count());
});

trait PeopleAndAcademicConstraintsTestHelpers
{
    private function student(string $companyId, string $no, ?string $cnic = null): Student
    {
        $s = new Student;
        $s->forceFill(['admission_no' => $no, 'first_name' => 'Ayesha', 'last_name' => 'Qureshi', 'gender' => 'female', 'cnic' => $cnic,
            'status_id' => $this->idOf('student_statuses', $companyId, 'active'), 'admitted_on' => '2026-10-01'])->save();

        return $s;
    }
}
