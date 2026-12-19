<?php

namespace Tests\Feature\Certificates;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\User;
use App\Support\Rbac\DefaultRoles;
use App\Support\Tenancy\CurrentTenant;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Tests\Feature\Core\CoreTestCase;

/** Builds an institute with catalogue, students and finished enrolments straight in SQL (fast, no other module needed). */
abstract class CertificatesTestCase extends CoreTestCase
{
    protected Company $company;

    protected Branch $branch;

    protected User $owner;

    protected function setUp(): void
    {
        parent::setUp();
        Storage::fake('local');
        Storage::fake('public');
        Setting::flush();
        DefaultRoles::sync();
        ['company' => $this->company, 'branch' => $this->branch, 'owner' => $this->owner] = $this->institute('Moon Creations', 'MCSIT');
        app(CurrentTenant::class)->withoutTenancy(function () {
            LookupSeeder::seedFor($this->company->id);
            CatalogSeeder::seedFor($this->company->id);
        });
    }

    /** Run as the institute + branch (jobs, services). */
    protected function asTenant(callable $fn, ?Company $company = null, ?Branch $branch = null): mixed
    {
        return app(CurrentTenant::class)->runAs(($company ?? $this->company)->id, ($branch ?? $this->branch)->id, $fn);
    }

    protected function teacher(?Branch $branch = null, ?Company $company = null): User
    {
        return $this->staff($company ?? $this->company, ['teacher'], [$branch ?? $this->branch]);
    }

    /**
     * A finished enrolment: student, enrolment in the first diploma-like program, every course run done, marks entered.
     *
     * @return array{student: string, enrollment: string, items: list<string>, program: string}
     */
    protected function finishedEnrollment(?Company $company = null, ?Branch $branch = null, array $opts = []): array
    {
        $company ??= $this->company;
        $branch ??= $this->branch;
        $now = now();
        $studentId = (string) Str::uuid7();
        $status = DB::table('student_statuses')->where('company_id', $company->id)->where('code', 'active')->value('id');
        $name = $opts['name'] ?? ['Muhammad', 'Ali Raza Khan'];

        DB::table('students')->insert([
            'id' => $studentId, 'company_id' => $company->id, 'branch_id' => $branch->id,
            'admission_no' => $opts['admission_no'] ?? 'ADM-'.random_int(100000, 999999), 'first_name' => $name[0], 'last_name' => $name[1],
            'gender' => 'male', 'cnic' => $opts['cnic'] ?? str_pad((string) random_int(1, 999999999999), 13, '8', STR_PAD_LEFT), 'status_id' => $status,
            'admitted_on' => '2026-01-01', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $guardian = (string) Str::uuid7();
        DB::table('guardians')->insert(['id' => $guardian, 'company_id' => $company->id, 'name' => 'Muhammad Younas Khan', 'created_at' => $now, 'updated_at' => $now]);
        DB::table('student_guardians')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'student_id' => $studentId, 'guardian_id' => $guardian, 'relationship' => 'father', 'is_primary' => true, 'created_at' => $now, 'updated_at' => $now]);

        $program = DB::table('programs')->where('company_id', $company->id)->where('code', $opts['program'] ?? 'DIT-6M')->value('id')
            ?? DB::table('programs')->where('company_id', $company->id)->orderBy('code')->value('id');
        $pace = DB::table('pace_plans')->where('company_id', $company->id)->value('id');
        $enrollment = (string) Str::uuid7();
        DB::table('enrollments')->insert([
            'id' => $enrollment, 'company_id' => $company->id, 'branch_id' => $branch->id, 'student_id' => $studentId, 'program_id' => $program, 'pace_plan_id' => $pace,
            'enrolled_on' => '2026-01-02', 'joining_date' => '2026-01-05', 'status' => 'active', 'created_at' => $now, 'updated_at' => $now,
        ]);

        $courses = DB::table('program_courses')->where('company_id', $company->id)->where('program_id', $program)->orderBy('sequence')->pluck('course_id');
        $courses = $courses->isEmpty() ? DB::table('courses')->where('company_id', $company->id)->limit(3)->pluck('id') : $courses->take($opts['courses'] ?? 3);
        $components = DB::table('assessment_components')->where('company_id', $company->id)->get();
        $room = DB::table('rooms')->where('company_id', $company->id)->where('branch_id', $branch->id)->orderBy('name')->value('id');
        $slot = DB::table('time_slots')->where('company_id', $company->id)->where('branch_id', $branch->id)->orderBy('starts_at')->value('id');
        $items = [];

        foreach ($courses->values() as $i => $courseId) {
            $item = (string) Str::uuid7();
            $items[] = $item;
            DB::table('enrollment_items')->insert([
                'id' => $item, 'company_id' => $company->id, 'enrollment_id' => $enrollment, 'course_id' => $courseId, 'sequence' => $i + 1,
                'room_id' => $room, 'slot_id' => $slot, 'slot_count' => 1, 'teacher_id' => $opts['teacher_id'] ?? null,
                'starts_on' => now()->subDays(60 - $i * 15)->toDateString(), 'ends_on' => now()->subDays(46 - $i * 15)->toDateString(),
                'status' => $opts['item_status'] ?? 'done', 'created_at' => $now, 'updated_at' => $now,
            ]);

            $factor = array_key_exists('marks', $opts) ? $opts['marks'] : 0.8;
            if ($factor !== null) {
                foreach ($components as $c) {
                    DB::table('enrollment_marks')->insert([
                        'id' => (string) Str::uuid7(), 'company_id' => $company->id, 'enrollment_item_id' => $item, 'component_id' => $c->id,
                        'obtained' => round($c->max_marks * $factor, 2), 'max_marks' => $c->max_marks, 'created_at' => $now, 'updated_at' => $now,
                    ]);
                }
            }
        }

        return ['student' => $studentId, 'enrollment' => $enrollment, 'items' => $items, 'program' => $program];
    }
}
