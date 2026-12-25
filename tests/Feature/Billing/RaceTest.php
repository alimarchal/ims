<?php

namespace Tests\Feature\Billing;

use App\Models\Academic\Enrollment;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Accounting\AccountingBridge;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(RaceHelpers::class);

/**
 * Two or more people press Save at the same moment: every request is its own process and goes through the whole application. Fixtures are
 * committed (the next test rebuilds the database). One booking may win, the others get a rule message, never a 500.
 */
test('money: the same invoice, receipt, refund and cash day are booked once', function () {
    $cashier = $this->cashier();
    for ($round = 0; $round < $this->rounds; $round++) {
        // the same form twice within the duplicate window: one receipt, the same answer
        [$s, $e] = $this->enrolled();
        $pay = fn (Student $s, array $more = []) => ['POST', '/payments', $more + ['student_id' => $s->id, 'amount' => 500, 'method' => 'cash', 'mode' => 'auto', 'invoice_ids' => [$this->openInvoice($s)]]];
        $window = ['ims.security.duplicate_window' => 15, 'cache.default' => 'database'];
        [$a, $b] = $this->race([$pay($s), $pay($s)], $cashier, $window);
        expect([$a['status'], $b['status'], $a['body']['payment_id'] ?? 1])->toBe([201, 201, $b['body']['payment_id'] ?? 2])->and($this->receipts($s))->toBe(1);

        // two cashiers, two different forms, one invoice
        [$s] = $this->enrolled();
        $this->oneWins($this->race([$pay($s), $pay($s, ['reference' => 'second'])], [$cashier, $this->owner]), 'invoice_overpaid');
        expect($this->receipts($s))->toBe(1);

        // one advance paid back twice
        [$s] = $this->enrolled();
        $receipt = $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => 900, 'method' => 'cash'], $this->owner));
        $back = fn (string $why) => ['POST', "/payments/{$receipt->id}/refund", ['amount' => 400, 'method' => 'cash', 'reason' => $why]];
        $this->oneWins($this->race([$back('He asked'), $back('She asked')], $this->owner), 'refund_too_high');

        // a receipt voided while the advance of another one is spent, and the enrolment frozen or dropped while money comes in
        [$s, $e] = $this->enrolled();
        $first = $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => 700, 'method' => 'cash'], $this->owner));
        $this->race([
            ['POST', "/payments/{$first->id}/void", ['reason' => 'Wrong student']],
            ['POST', '/payments', ['student_id' => $s->id, 'amount' => 100, 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true, 'use_credit' => true]],
            ['POST', "/lifecycle/enrollments/{$e->id}/".($round % 2 ? 'drop' : 'freeze'), ['reason' => 'Travel', 'expected_status' => 'active']],
            ['POST', "/students/{$s->id}/transfer", ['to_branch_id' => $this->branchB->id, 'effective_on' => '2027-03-01', 'reason' => 'Moved house']],
        ], $this->owner);
    }
    // the day is closed twice while a receipt is being written
    [$s] = $this->enrolled();
    $close = fn (int $n) => ['POST', '/cashbook/close', ['date' => '2027-03-01', 'counted_cash' => $n]];
    $this->race([$close(100), $close(200), ['POST', '/payments', ['student_id' => $s->id, 'amount' => 50, 'method' => 'cash', 'mode' => 'auto']]], $this->owner);
    $cash = fn (string $table, string $date) => (float) DB::table($table)->where('branch_id', $this->branchA->id)->where($date, '2027-03-01')->where('method', 'cash')->where('status', 'posted')->sum('amount');
    expect(DB::table('cash_closings')->count())->toBe(1)
        ->and((float) DB::table('cash_closings')->value('expected_cash'))->toBe($cash('payments', 'received_on') - $cash('refunds', 'refunded_on'));
    $this->totalsAgree();
});

test('seats and schedules: one seat, one enrolment, and every date follows the holidays', function () {
    $join = ['program_id' => $this->program->id, 'pace_plan_id' => $this->regular->id, 'joining_date' => '2027-03-01'];
    $enrol = fn (Student $s, array $more = []) => ['POST', '/enrollments', $more + ['student_id' => $s->id] + $join];
    for ($round = 0; $round < $this->rounds; $round++) {
        $seat = ['room_id' => $this->room->id, 'slot_id' => $this->slots[$round]->id];
        [$one, $two, $three] = [$this->student(), $this->student(), $this->student()];
        $this->oneWins($this->race([$enrol($one, $seat + ['payment' => ['amount' => 100, 'method' => 'cash']]), $enrol($two, $seat)], $this->owner), null);  // two seats: both fit
        $this->oneWins($this->race([$enrol($three, $seat), $enrol($this->student(), $seat)], $this->owner), 'seat_unavailable', 0);
        $this->oneWins($this->race([$enrol($three), $enrol($three, ['joining_date' => '2027-03-02'])], $this->owner), 'enrollment_exists');

        // a holiday comes and goes while schedules are made, moved and held
        $day = '2027-03-0'.(3 + $round);
        $holiday = ['date' => $day, 'name' => 'Strike', 'kind' => 'custom', 'is_closed' => true];
        $e = $this->enrollmentOf($three);
        $answers = $this->race([['POST', '/calendar/holidays', $holiday], ['POST', '/calendar/holidays', $holiday + ['name_ur' => 'x']], $enrol($this->student()),
            ['POST', "/enrollments/{$e}/shift", ['from' => '2027-03-05', 'reason' => 'Asked for time']], ['POST', '/lifecycle/enrollments/'.$this->enrollmentOf($one).'/freeze', ['reason' => 'Travel', 'expected_status' => 'active']]], $this->owner);
        expect(DB::table('holidays')->where('date', $day)->where('name', 'Strike')->count())->toBe(1, json_encode($answers));
        $this->schedulesFollowCalendar();
        $id = DB::table('holidays')->where('date', $day)->where('name', 'Strike')->value('id');
        $this->race([['DELETE', "/calendar/holidays/{$id}", []], ['DELETE', "/calendar/holidays/{$id}", []], $enrol($this->student()),
            ['POST', '/lifecycle/enrollments/'.$this->enrollmentOf($one).'/rejoin', ['reason' => 'Back', 'expected_status' => 'frozen']]], $this->owner);
        $this->schedulesFollowCalendar();
    }
    $this->totalsAgree();
});

test('admission and certificate: one CNIC, one number, one certificate', function () {
    for ($round = 0; $round < $this->rounds; $round++) {
        $form = fn (string $name, ?string $cnic, string $mobile) => ['POST', '/students', ['first_name' => $name, 'last_name' => 'Khan', 'gender' => 'male', 'cnic' => $cnic, 'dob' => '2004-05-06', 'admitted_on' => '2027-03-01',
            'contacts' => [['kind' => 'mobile', 'value' => $mobile, 'is_primary' => true]],
            'guardians' => [['name' => 'Father', 'relationship' => 'father', 'is_primary' => true, 'contacts' => [['kind' => 'mobile', 'value' => '0345000000'.$round]]]]]];
        $cnic = '82101-123456'.$round.'-1';
        $answers = $this->race([$form('Ali', $cnic, '0300-111111'.$round), $form('Aly', $cnic, '0300-222222'.$round), $form('Omar', null, '0300-333333'.$round), $form('Umar', null, '0300-333333'.$round)], $this->owner);
        expect(collect($answers)->countBy('status')->all())->toEqual([201 => 2, 422 => 2]);
    }
    $numbers = DB::table('students')->pluck('admission_no')->map(fn ($n) => (int) substr($n, -5))->sort()->values()->all();
    expect($numbers)->toBe(range(1, 2 * $this->rounds));

    [$s, $e] = $this->enrolled();
    DB::table('enrollment_items')->where('enrollment_id', $e->id)->update(['status' => 'done']);
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($s, ['amount' => 9000, 'method' => 'cash', 'include_scheduled' => true], $this->owner));
    $issue = ['POST', '/certificates/issue', ['enrollments' => [$e->id], 'template' => 'classic_gold', 'language' => 'en']];
    $answers = $this->race([$issue, $issue], $this->owner);
    expect(array_sum(array_map(fn ($a) => $a['body']['issued'], $answers)))->toBe(1, json_encode($answers))->and(DB::table('certificate_issues')->count())->toBe(1);
});

trait RaceHelpers
{
    private int $rounds = 2;

    protected function refreshTestDatabase()
    {
        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh', $this->migrateFreshUsing());
        }
        RefreshDatabaseState::$migrated = false;
        DefaultRoles::sync();
    }

    /**
     * @param  list<array{0: string, 1: string, 2: array<string, mixed>}>  $requests  method, url, body
     * @param  User|list<User>  $by
     * @return list<array{status: int, body: mixed}>
     */
    private function race(array $requests, User|array $by, array $config = []): array
    {
        $workers = $pipes = $out = [];
        foreach ($requests as $i => [$method, $url, $body]) {
            $workers[$i] = proc_open([PHP_BINARY, base_path('tests/Support/race_worker.php')], [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']], $pipes[$i], base_path());
            fwrite($pipes[$i][0], json_encode(['method' => $method, 'url' => $url, 'body' => $body, 'config' => $config, 'now' => now()->toDateTimeString(),
                'user' => (is_array($by) ? $by[$i] : $by)->id, 'branch' => $this->branchA->id])."\n");
        }
        foreach ($workers as $i => $worker) {
            $said = fgets($pipes[$i][1]);
            if ($said !== "ready\n") {
                proc_terminate($worker);
                $this->fail($said.stream_get_contents($pipes[$i][1]).stream_get_contents($pipes[$i][2]));
            }
        }
        foreach ($workers as $i => $worker) {
            fwrite($pipes[$i][0], "go\n");
        }
        foreach ($workers as $i => $worker) {
            $text = stream_get_contents($pipes[$i][1]);
            $out[$i] = json_decode($text, true) ?? ['status' => 0, 'body' => $text.stream_get_contents($pipes[$i][2])];
            proc_close($worker);
        }
        foreach ($out as $i => $answer) {
            $said = Str::limit(json_encode($out[$i]), 600);
            $this->assertContains($out[$i]['status'], [200, 201, 302, 303, 404, 422], "{$requests[$i][1]}: {$said}");
            $this->assertNotSame('try_again', $out[$i]['body']['reason'] ?? null, "{$requests[$i][1]}: {$said}");
        }

        return $out;
    }

    /** Every answer is a success except those refused with $reason (null = nobody is refused). */
    private function oneWins(array $answers, ?string $reason, int $winners = 1): void
    {
        $reasons = array_values(array_filter(array_map(fn ($a) => $a['body']['reason'] ?? null, $answers)));
        $this->assertSame($reason === null ? [] : array_fill(0, count($answers) - $winners, $reason), $reasons, json_encode($answers));
    }

    /** @return array{Student, Enrollment} the admission fee of 500 is issued, the rest is scheduled */
    private function enrolled(): array
    {
        $s = $this->student(first: 'S'.Str::random(4));

        return [$s, $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15', 'room_id' => null, 'slot_id' => null]), $this->owner))];
    }

    private function openInvoice(Student $s): string
    {
        return DB::table('invoices')->where('student_id', $s->id)->where('status', 'issued')->value('id');
    }

    private function enrollmentOf(Student $s): string
    {
        return DB::table('enrollments')->where('student_id', $s->id)->value('id');
    }

    private function receipts(Student $s): int
    {
        return DB::table('payments')->where('student_id', $s->id)->count();
    }

    /** What the invoices say is paid, what the receipts gave them and the ledger are the same money. */
    private function totalsAgree(): void
    {
        $given = DB::table('payment_allocations as a')->join('payments as p', 'p.id', '=', 'a.payment_id')->where('p.status', 'posted')->groupBy('a.invoice_id')->selectRaw('a.invoice_id, sum(a.amount) as s')->pluck('s', 'invoice_id');
        foreach (DB::table('invoices')->get(['id', 'paid_amount', 'total', 'balance']) as $i) {
            $this->assertEqualsWithDelta((float) ($given[$i->id] ?? 0), (float) $i->paid_amount, 0.001, "invoice {$i->id}");
        }
        foreach (['payments' => 'RCT', 'invoices' => 'INV'] as $table => $kind) {
            $numbers = DB::table($table)->where('branch_id', $this->branchA->id)->whereNotNull('number')->pluck('number')->map(fn ($n) => (int) substr($n, -6))->sort()->values()->all();
            $this->assertSame($numbers === [] ? [] : range(1, count($numbers)), $numbers, "{$kind} numbers have no gap");
        }
        $this->assertSame([], app(AccountingBridge::class)->verify($this->company->id)['problems']);
    }

    /** No open course run starts or ends on a closed day. */
    private function schedulesFollowCalendar(): void
    {
        $bad = DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')->join('holidays as h', fn ($j) => $j->on('h.company_id', '=', 'e.company_id')
            ->where(fn ($w) => $w->on('h.date', '=', 'i.starts_on')->orOn('h.date', '=', 'i.ends_on')))->where('h.is_closed', true)->whereIn('i.status', ['planned', 'running'])->where('e.status', 'active')->get(['i.id', 'i.starts_on', 'i.ends_on', 'h.name']);
        $this->assertSame([], $bad->all(), json_encode($bad));
    }
}
