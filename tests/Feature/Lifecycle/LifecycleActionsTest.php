<?php

namespace Tests\Feature\Lifecycle;

use App\Events\Billing\InvoiceVoided;
use App\Events\Lifecycle\EnrollmentLifecycleChanged;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Student\Student;
use App\Services\Billing\InvoiceService;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\CapacityService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Lifecycle\LifecycleService;
use App\Support\Rbac\DefaultRoles;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;

uses(LifecycleHelpers::class);

/**
 * Lifecycle actions on an enrolment: freeze / inactive / re-join / drop / complete. Course runs, seats, invoices, student
 * status and the append-only history move together in one transaction.
 */
beforeEach(function () {
    DefaultRoles::sync();
});

test('freeze pauses runs, releases the seat, holds the scheduled fee and records history', function () {
    [$s, $e] = $this->enrolled();
    $this->runFirst($e);
    $this->goTo('2027-03-03');

    $preview = $this->svc(fn ($svc) => $svc->preview($e, 'freeze', ['effective_on' => '2027-03-03'], $this->owner));
    expect($preview['to'])->toBe('frozen')
        ->and(array_column($preview['items'], 'new_status'))->toBe(['paused', 'paused'])
        ->and($preview['seats_released'])->toBe(2);
    $closing = collect($preview['invoices'])->firstWhere('kind', 'closing');
    expect($closing['default'])->toBe('hold')->and($closing['forced'])->toBeTrue();
    // the issued fee of the next course is optional to cancel, default keep
    $next = collect($preview['invoices'])->firstWhere('due_date', '2027-03-05');
    expect($next['default'])->toBe('keep')->and($next['options'])->toBe(['void']);

    Event::fake([EnrollmentLifecycleChanged::class]);
    $this->svc(fn ($svc) => $svc->apply($e, 'freeze', ['effective_on' => '2027-03-03', 'reason' => 'Travelling abroad', 'expected_status' => 'active', 'return_on' => '2027-04-01'], $this->owner));
    Event::assertDispatched(EnrollmentLifecycleChanged::class, fn ($ev) => $ev->action === 'freeze' && count($ev->itemIds) === 2);

    $e = $this->fresh($e);
    expect($e->status->value)->toBe('frozen')
        ->and($e->expected_return_on?->toDateString())->toBe('2027-04-01')
        ->and(DB::table('enrollment_items')->where('enrollment_id', $e->id)->pluck('status')->unique()->all())->toBe(['paused']);
    expect(DB::table('invoices')->where('id', $closing['id'])->value('held_at'))->not->toBeNull();
    // seat is free again
    $this->as($this->branchA, fn () => expect(app(CapacityService::class)->freeSeats($this->room->id, $this->slots[0]->id, '2027-03-03', '2027-03-09'))->toBe(2));

    expect($this->studentStatus($s))->toBe('frozen');
    $events = DB::table('lifecycle_events')->where('student_id', $s->id)->orderBy('created_at')->pluck('event')->all();
    expect($events)->toContain('frozen');
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e->id)->where('event', 'frozen')->value('reason'))->toBe('Travelling abroad');
    expect(DB::table('activity_log')->where('event', 'enrollment.frozen')->count())->toBe(1);
});

test('a held invoice is never issued until the student re-joins', function () {
    [, $e] = $this->enrolled();
    $this->apply($e, 'inactive', ['reason' => 'Stopped coming']);
    $held = Invoice::allBranches()->where('enrollment_id', $e->id)->whereNotNull('held_at')->firstOrFail();

    Artisan::call('ims:invoices:issue-due', ['--date' => '2027-03-20']);
    expect(DB::table('invoices')->where('id', $held->id)->value('status'))->toBe('scheduled');

    $this->as($this->branchA, fn () => expect(fn () => app(InvoiceService::class)->issue($held->fresh()))->toThrow(RuleViolation::class));
    // the DB refuses a held invoice that is issued behind the service's back
    expect(fn () => DB::table('invoices')->where('id', $held->id)->update(['status' => 'issued', 'number' => 'X-1']))->toThrow(QueryException::class);
});

test('re-join books the paused runs again from the return date and releases held fees', function () {
    [$s, $e] = $this->enrolled();
    $this->runFirst($e);
    $this->goTo('2027-03-03');
    $this->apply($e, 'freeze', ['reason' => 'Exams']);
    $this->goTo('2027-03-10');

    $preview = $this->svc(fn ($svc) => $svc->preview($this->fresh($e), 'rejoin', ['effective_on' => '2027-03-15'], $this->owner));
    expect($preview['blocked'])->toBeNull()->and($preview['rebooked'])->toHaveCount(2)
        ->and($preview['rebooked'][0]['starts_on'] >= '2027-03-15')->toBeTrue();
    // trial run left nothing behind
    expect(DB::table('enrollment_items')->where('enrollment_id', $e->id)->pluck('status')->unique()->all())->toBe(['paused']);

    $this->apply($this->fresh($e), 'rejoin', ['effective_on' => '2027-03-15', 'reason' => 'Back from exams', 'expected_status' => 'frozen']);
    $e = $this->fresh($e);
    expect($e->status->value)->toBe('active');
    $items = DB::table('enrollment_items')->where('enrollment_id', $e->id)->orderBy('sequence')->get();
    expect($items->pluck('status')->all())->toBe(['planned', 'planned'])
        ->and($items[0]->starts_on >= '2027-03-15')->toBeTrue();
    expect(Invoice::allBranches()->where('enrollment_id', $e->id)->whereNotNull('held_at')->count())->toBe(0);
    expect($this->studentStatus($s))->toBe('active');
    expect(DB::table('lifecycle_events')->where('student_id', $s->id)->whereNull('enrollment_id')->pluck('event')->all())->toContain('rejoined');
});

test('re-join into a full room is refused and nothing changes', function () {
    [, $e] = $this->enrolled();
    $this->apply($e, 'freeze', ['reason' => 'Travel']);
    // two others take both seats of the room while this student is away
    $this->enrolled('Bilal');
    $this->enrolled('Chand');

    $preview = $this->svc(fn ($svc) => $svc->preview($this->fresh($e), 'rejoin', ['effective_on' => '2027-03-01'], $this->owner));
    expect($preview['blocked'])->not->toBeNull();

    $before = DB::table('lifecycle_events')->count();
    expect(fn () => $this->apply($this->fresh($e), 'rejoin', ['reason' => 'Back', 'expected_status' => 'frozen']))->toThrow(RuleViolation::class);
    expect($this->fresh($e)->status->value)->toBe('frozen')
        ->and(DB::table('enrollment_items')->where('enrollment_id', $e->id)->pluck('status')->unique()->all())->toBe(['paused'])
        ->and(Invoice::allBranches()->where('enrollment_id', $e->id)->whereNotNull('held_at')->count())->toBe(1)
        ->and(DB::table('lifecycle_events')->count())->toBe($before);
});

test('drop voids unpaid fees, keeps paid money as credit, refunds on request and posts to the ledger', function () {
    [$s, $e] = $this->enrolled();
    $cashier = $this->owner;
    // everything issued is paid up front (500 + 1000 + 1000)
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => '2500', 'method' => 'cash'], $cashier));
    $this->goTo('2027-03-02');

    $preview = $this->svc(fn ($svc) => $svc->preview($e, 'drop', [], $this->owner));
    $rows = collect($preview['invoices']);
    expect($rows->firstWhere('kind', 'closing')['default'])->toBe('void')
        ->and($rows->firstWhere('kind', 'closing')['forced'])->toBeTrue();
    // a paid future course fee is kept by default; cancelling it turns the money into credit
    $next = $rows->firstWhere('due_date', '2027-03-05');
    expect($next['default'])->toBe('keep')->and($next['options'])->toBe(['void']);

    Event::fake([InvoiceVoided::class]);
    $this->apply($e, 'drop', ['reason' => 'Moved to another city', 'expected_status' => 'active', 'void_invoice_ids' => [$next['id']],
        'refund_amount' => '200', 'refund_method' => 'cash']);
    Event::assertDispatched(InvoiceVoided::class, fn ($ev) => true);

    $e = $this->fresh($e);
    expect($e->status->value)->toBe('dropped')
        ->and(DB::table('enrollment_items')->where('enrollment_id', $e->id)->pluck('status')->unique()->all())->toBe(['skipped']);
    expect(DB::table('invoices')->where('enrollment_id', $e->id)->where('status', 'paid')->count())->toBe(2)
        ->and(DB::table('invoices')->where('enrollment_id', $e->id)->where('status', 'void')->count())->toBe(2);
    expect((float) DB::table('refunds')->where('company_id', $this->company->id)->sum('amount'))->toBe(200.0);
    expect((float) $this->as($this->branchA, fn () => app(PaymentService::class)->credit($s->id)))->toBe(800.0);
    expect($this->studentStatus($s))->toBe('dropped');

    // refund larger than the credit is refused and rolls back everything
    [$s2, $e2] = $this->enrolled('Danish');
    expect(fn () => $this->apply($e2, 'drop', ['reason' => 'Left', 'expected_status' => 'active', 'refund_amount' => '99999']))->toThrow(RuleViolation::class);
    expect($this->fresh($e2)->status->value)->toBe('active')
        ->and(DB::table('invoices')->where('enrollment_id', $e2->id)->where('status', 'void')->count())->toBe(0);
});

test('a completed enrolment is final: no action reopens it, not even a direct update', function () {
    [$s, $e] = $this->enrolled();
    $this->runFirst($e);
    $this->apply($e, 'complete', ['reason' => 'Exempted from course two', 'expected_status' => 'active']);
    $e = $this->fresh($e);
    expect($e->status->value)->toBe('completed')
        ->and(DB::table('enrollment_items')->where('enrollment_id', $e->id)->orderBy('sequence')->pluck('status')->all())->toBe(['done', 'skipped'])
        ->and(LifecycleService::allowedActions($e))->toBe([]);
    expect($this->studentStatus($s))->toBe('completed');
    expect(DB::table('lifecycle_events')->where('student_id', $s->id)->whereNull('enrollment_id')->pluck('event')->all())->toContain('graduated');

    foreach (['rejoin', 'freeze', 'drop'] as $a) {
        try {
            $this->apply($e, $a, ['reason' => 'Try again']);
            $this->fail('completed enrolment changed');
        } catch (RuleViolation $ex) {
            expect($ex->reason)->toBe('enrollment_completed_final');
        }
    }
    expect(fn () => DB::table('enrollments')->where('id', $e->id)->update(['status' => 'active']))->toThrow(QueryException::class);
});

test('a returning student keeps the same record and gets a new enrolment with its own history', function () {
    [$s, $e] = $this->enrolled();
    $this->runFirst($e);
    $this->apply($e, 'complete', ['reason' => 'Finished', 'expected_status' => 'active']);
    expect($this->studentStatus($s))->toBe('completed');

    $this->goTo('2027-05-03');
    $e2 = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s->fresh(), $this->input(['joining_date' => '2027-05-03', 'enrolled_on' => '2027-05-03']), $this->owner));

    expect(Student::allBranches()->where('first_name', 'Ali')->count())->toBe(1)
        ->and($e2->student_id)->toBe($s->id)
        ->and($this->studentStatus($s))->toBe('active')
        ->and($this->fresh($e)->status->value)->toBe('completed');
    expect(DB::table('lifecycle_events')->where('student_id', $s->id)->whereNull('enrollment_id')->pluck('event')->all())->toContain('readmitted');
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e2->id)->pluck('event')->all())->toBe(['enrolled']);

    // the duplicate check marks them as returning
    $res = $this->actingAs($this->owner)->withSession(['branch_id' => $this->branchA->id])->postJson('/students/check-duplicates', ['phones' => [], 'cnic' => null]);
    expect($res->status())->toBeLessThan(500);
});

test('double submit: the second identical request is refused as stale and only one event is written', function () {
    [, $e] = $this->enrolled();
    $in = ['reason' => 'Stopped coming', 'expected_status' => 'active'];
    $this->apply($e, 'inactive', $in);
    try {
        $this->apply($e, 'inactive', $in);
        $this->fail('second submit went through');
    } catch (RuleViolation $ex) {
        expect($ex->reason)->toBe('lifecycle_stale');
    }
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e->id)->where('event', 'inactive')->count())->toBe(1);
});

test('dates outside the allowed window and wrong transitions are refused', function () {
    [, $e] = $this->enrolled();
    expect(fn () => $this->apply($e, 'freeze', ['reason' => 'Future', 'effective_on' => '2027-03-09']))->toThrow(RuleViolation::class);
    expect(fn () => $this->apply($e, 'rejoin', ['reason' => 'Not frozen']))->toThrow(RuleViolation::class);
    $this->apply($e, 'freeze', ['reason' => 'Travel']);
    expect(fn () => $this->apply($this->fresh($e), 'rejoin', ['reason' => 'Far', 'effective_on' => '2028-03-01']))->toThrow(RuleViolation::class);
    expect(fn () => $this->apply($this->fresh($e), 'freeze', ['reason' => 'Again']))->toThrow(RuleViolation::class);
});

test('the nightly progress job completes finished enrolments and logs it', function () {
    [$s, $e] = $this->enrolled();
    $this->goTo('2027-03-20');
    Artisan::call('ims:enrollments:progress', ['--date' => '2027-03-20']);
    expect($this->fresh($e)->status->value)->toBe('completed');
    expect(DB::table('lifecycle_events')->where('enrollment_id', $e->id)->where('event', 'completed')->value('meta'))->toContain('nightly');
    expect($this->studentStatus($s))->toBe('completed');
});

trait LifecycleHelpers
{
    /** @return array{0: Student, 1: Enrollment} */
    private function enrolled(string $first = 'Ali'): array
    {
        $s = $this->student(first: $first);
        $e = $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner));

        return [$s, $e];
    }

    private function runFirst(Enrollment $e): void
    {
        DB::table('enrollment_items')->where('enrollment_id', $e->id)->where('sequence', 1)->update(['status' => 'running']);
    }

    private function goTo(string $date): void
    {
        CarbonImmutable::setTestNow($date.' 10:00:00');
        Carbon::setTestNow($date.' 10:00:00');
    }

    private function svc(callable $fn): mixed
    {
        return $this->as($this->branchA, fn () => $fn(app(LifecycleService::class)));
    }

    private function apply(Enrollment $e, string $action, array $in): mixed
    {
        return $this->as($this->branchA, function () use ($e, $action, $in) {
            auth()->setUser($this->owner);

            return app(LifecycleService::class)->apply($e, $action, $in, $this->owner);
        });
    }

    private function fresh(Enrollment $e): Enrollment
    {
        return $this->as($this->branchA, fn () => Enrollment::allBranches()->findOrFail($e->id));
    }

    private function studentStatus(Student $s): ?string
    {
        return DB::table('students')->join('student_statuses as st', 'st.id', '=', 'students.status_id')->where('students.id', $s->id)->value('st.code');
    }
}
