<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Academic\Room;
use App\Models\Academic\TimeSlot;
use App\Models\Branch;
use App\Models\Company;
use App\Models\Fee\FeeType;
use App\Models\Student\Student;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\LookupSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Core\CoreTestCase;

/**
 * Billing fixtures: an institute with two branches, the demo catalogue, plus a small deterministic test program
 * "TST" (two courses of 4 contact hours = 4 working days at 1 h/day) priced 1000 / course, registration 500, certificate 300.
 * "Today" is Monday 2027-03-01.
 */
abstract class BillingTestCase extends CoreTestCase
{
    protected Company $company;

    protected Branch $branchA;

    protected Branch $branchB;

    protected User $owner;

    protected Program $program;

    protected PacePlan $regular;

    protected PacePlan $fast;

    protected Room $room;

    /** @var list<TimeSlot> */
    protected array $slots;

    protected function setUp(): void
    {
        parent::setUp();
        CarbonImmutable::setTestNow('2027-03-01 10:00:00');
        \Illuminate\Support\Carbon::setTestNow('2027-03-01 10:00:00');
        $this->world();
    }

    protected function tearDown(): void
    {
        CarbonImmutable::setTestNow();
        \Illuminate\Support\Carbon::setTestNow();
        parent::tearDown();
    }

    protected function world(): void
    {
        ['company' => $this->company, 'branch' => $this->branchA, 'owner' => $this->owner] = $this->institute('Moon Test');
        $this->branchB = $this->branch($this->company, 'B2', 'Second');
        LookupSeeder::seedFor($this->company->id);
        CatalogSeeder::seedFor($this->company->id);

        $this->as($this->branchA, function () {
            $now = now();
            $row = fn (array $d) => ['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'created_at' => $now, 'updated_at' => $now] + $d;
            $c1 = $row(['code' => 'T1', 'name' => 'Test One', 'credit_hours' => 4]);
            $c2 = $row(['code' => 'T2', 'name' => 'Test Two', 'credit_hours' => 4]);
            DB::table('courses')->insert([$c1, $c2]);
            $p = $row(['code' => 'TST', 'name' => 'Test Program', 'kind' => 'certificate', 'duration_months' => 1]);
            DB::table('programs')->insert($p);
            DB::table('program_courses')->insert([
                $row(['program_id' => $p['id'], 'course_id' => $c1['id'], 'sequence' => 1]),
                $row(['program_id' => $p['id'], 'course_id' => $c2['id'], 'sequence' => 2]),
            ]);
            $type = fn (string $code) => FeeType::query()->where('code', $code)->value('id');
            $rate = fn (array $d) => $row($d + ['course_id' => null, 'program_id' => null, 'effective_to' => null]);
            DB::table('fee_rates')->insert([
                $rate(['fee_type_id' => $type('tuition'), 'course_id' => $c1['id'], 'amount' => '1000.00', 'effective_from' => '2025-01-01']),
                $rate(['fee_type_id' => $type('tuition'), 'course_id' => $c2['id'], 'amount' => '1000.00', 'effective_from' => '2025-01-01', 'effective_to' => '2027-03-04']),
                // future-dated increase of course 2 (for price lock tests)
                $rate(['fee_type_id' => $type('tuition'), 'course_id' => $c2['id'], 'amount' => '1500.00', 'effective_from' => '2027-03-05']),
                $rate(['fee_type_id' => $type('diploma'), 'program_id' => $p['id'], 'amount' => '300.00', 'effective_from' => '2025-01-01']),
                $rate(['fee_type_id' => $type('registration'), 'program_id' => $p['id'], 'amount' => '500.00', 'effective_from' => '2025-01-01']),
            ]);
            $this->program = Program::query()->findOrFail($p['id']);
            $this->regular = PacePlan::query()->where('code', 'regular')->firstOrFail();
            $this->fast = PacePlan::query()->where('code', 'fast_track')->firstOrFail();
            $this->room = Room::query()->where('name', 'Lab 1')->firstOrFail();
            $this->room->forceFill(['capacity' => 2])->save();
            $this->slots = TimeSlot::query()->orderBy('sort')->orderBy('starts_at')->get()->all();
        });
    }

    /** Run as the institute in a branch (no signed-in user). */
    protected function as(Branch $branch, callable $fn): mixed
    {
        return app(CurrentTenant::class)->runAs($this->company->id, $branch->id, $fn);
    }

    protected function student(?Branch $branch = null, string $first = 'Ali'): Student
    {
        $branch ??= $this->branchA;

        return $this->as($branch, function () use ($first) {
            $s = new Student(['first_name' => $first, 'last_name' => 'Khan', 'gender' => 'male', 'admitted_on' => '2027-03-01']);
            $s->forceFill([
                'admission_no' => 'T-'.Str::upper(Str::random(6)),
                'status_id' => DB::table('student_statuses')->where('company_id', $this->company->id)->where('code', 'active')->value('id'),
            ])->save();

            return $s;
        });
    }

    /** @return array<string, mixed> */
    protected function input(array $extra = []): array
    {
        return $extra + [
            'program_id' => $this->program->id,
            'pace_plan_id' => $this->regular->id,
            'joining_date' => '2027-03-01',
            'enrolled_on' => '2027-03-01',
            'room_id' => $this->room->id,
            'slot_id' => $this->slots[0]->id,
        ];
    }

    protected function cashier(string $role = 'receptionist', ?Branch $branch = null): User
    {
        return $this->staff($this->company, [$role], [$branch ?? $this->branchA]);
    }
}
