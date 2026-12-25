<?php

namespace Tests\Feature\Billing;

use App\Exceptions\RuleViolation;
use App\Models\Student\Student;
use App\Services\Billing\LateFeeService;
use App\Services\Billing\PaymentService;
use App\Services\Catalog\HolidayService;
use App\Services\Enrollment\CalendarReschedule;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Enrollment\ScheduleRebuilder;
use App\Services\Lifecycle\LifecycleService;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

uses(HolidayRandomTestHelpers::class);

/*
 * Random days at an institute (fixed seeds, so a failure can be repeated): closed days and off days come and go between other work.
 * The message of a failure lists the steps that led to it.
 */

test('dates are always what a calendar worked out by hand says', function (int $seed) {
    mt_srand($seed);
    $this->calm(500);
    [$holidays, $off, $enrolled] = [[], [0], []];
    $open = function (string $day, string $branch) use (&$holidays, &$off) {
        $closed = array_filter($holidays, fn ($h) => $h['date'] === $day && in_array($h['branch'], [null, $branch], true));

        return $closed === [] && ! in_array((int) date('w', strtotime($day)), $off, true);
    };
    $first = function (string $day, string $branch) use ($open) {
        for (; ! $open($day, $branch); $day = $this->day($day, 1));

        return $day;
    };
    $last = function (string $day, int $classes, string $branch) use ($open) {
        for (; ! $open($day, $branch) || --$classes > 0; $day = $this->day($day, 1));

        return $day;
    };
    $enrol = function () use (&$enrolled, $first) {
        $branch = mt_rand(0, 1) ? $this->branchA : $this->branchB;
        $fast = mt_rand(0, 3) === 0;
        $join = $this->day('2027-03-10', mt_rand(0, 30));
        $e = $this->as($branch, fn () => app(ScheduleGenerator::class)->create($this->student($branch), $this->input(
            ['joining_date' => $join, 'room_id' => null, 'slot_id' => null, 'pace_plan_id' => ($fast ? $this->fast : $this->regular)->id]), $this->owner));
        $enrolled[] = ['enrollment' => $e, 'branch' => $branch->id, 'classes' => $fast ? 2 : 4, 'from' => $first($join, $branch->id)];
        $this->steps[] = "enrol from $join";
    };
    $check = function () use (&$enrolled, $first, $last) {
        foreach ($enrolled as $x) {
            $start = $first($x['from'], $x['branch']);
            $end = $last($start, $x['classes'], $x['branch']);
            $next = $first($this->day($end, 1), $x['branch']);
            $close = $last($next, $x['classes'], $x['branch']);
            $this->assertSame([[$start, $end], [$next, $close]], DB::table('enrollment_items')->where('enrollment_id', $x['enrollment']->id)->orderBy('sequence')->get()
                ->map(fn ($i) => [$i->starts_on, $i->ends_on])->all(), $this->story());
            $this->assertSame([$start, $next, $close], DB::table('invoices')->where('enrollment_id', $x['enrollment']->id)->orderBy('id')->pluck('due_date')->slice(1)->values()->all(), $this->story());
        }
    };

    for ($i = 0; $i < 4; $i++) {
        $enrol();
    }
    for ($step = 0; $step < 16; $step++) {
        $money = $this->money();
        $n = mt_rand(0, 9);
        if ($n <= 4 || $holidays === []) {
            $data = ['date' => $this->day('2027-03-01', mt_rand(0, 60)), 'name' => 'x', 'kind' => 'custom', 'branch_id' => [null, null, $this->branchA->id, $this->branchB->id][mt_rand(0, 3)]];
            if (array_filter($holidays, fn ($h) => $h['date'] === $data['date'])) {
                continue;
            }
            $this->steps[] = "close {$data['date']} ".($data['branch_id'] ?? 'everywhere');
            $holidays[] = ['row' => $this->here(fn () => app(HolidayService::class)->create($data)), 'date' => $data['date'], 'branch' => $data['branch_id']];
        } elseif ($n <= 6) {
            $k = array_rand($holidays);
            $this->steps[] = 'open '.$holidays[$k]['date'];
            $this->here(fn () => app(HolidayService::class)->delete($holidays[$k]['row']));
            unset($holidays[$k]);
        } elseif ($n === 7) {
            $off = [[0], [0, 5], [5], [0, 6]][mt_rand(0, 3)];
            $this->steps[] = 'weekly off '.implode(',', $off);
            $this->here(fn () => app(HolidayService::class)->setWeeklyOff($off, null));
        } else {
            $enrol();
            $money = $this->money();
        }
        $this->assertSame($money, $this->money(), $this->story());
        $check();
    }
})->with([1, 2, 3]);

test('closing a day and opening it again changes nothing, at any moment of any schedule', function (int $seed) {
    mt_srand($seed);
    $this->calm(mt_rand(0, 1) ? 500 : 2);   // 2 seats: rooms fill up
    $today = '2027-03-01';
    [$holidays, $enrolled] = [[], []];
    $service = app(HolidayService::class);
    $some = function () use (&$enrolled) {
        return $enrolled[array_rand($enrolled)]->fresh();
    };

    for ($step = 0; $step < 45; $step++) {
        $n = mt_rand(0, 15);
        if ($n <= 2) {
            $today = $this->day($today, mt_rand(1, 4));
            $this->steps[] = "== $today";
            CarbonImmutable::setTestNow("$today 08:00:00");
            Carbon::setTestNow("$today 08:00:00");
            if (mt_rand(0, 3)) {   // the nightly jobs, sometimes missed
                $this->artisan('ims:invoices:issue-due');
                $this->artisan('ims:enrollments:progress');
                if (mt_rand(0, 1)) {
                    $this->here(fn () => app(LateFeeService::class)->applyForCurrentBranch($today));
                }
            }
        } elseif ($n <= 5) {
            $join = $this->day($today, mt_rand(-3, 15));
            $this->attempt("enrol from $join", function () use (&$enrolled, $join, $today) {
                $enrolled[] = $this->here(fn () => app(ScheduleGenerator::class)->create($this->student(),
                    $this->input(['joining_date' => $join, 'enrolled_on' => $today, 'slot_id' => $this->slots[mt_rand(0, 1)]->id]), $this->owner));
            });
        } elseif ($n <= 9) {
            $day = $this->day($today, mt_rand(-6, 12));
            if (array_filter($holidays, fn ($h) => $h->date->toDateString() === $day)) {
                continue;
            }
            $this->steps[] = "close $day";
            $data = ['date' => $day, 'name' => 'x', 'kind' => 'custom'];
            $before = $this->dates();
            $told = $this->here(fn () => $service->preview(fn ($s) => $s->create($data)))->message(true);
            $this->assertSame($before, $this->dates(), $this->story());
            $h = null;
            $this->moves($today, function () use (&$h, $service, $data) {
                $h = $this->here(fn () => $service->create($data));
            });
            $this->assertSame($told, app(CalendarReschedule::class)->last->message(true), $this->story());
            if (mt_rand(0, 1)) {
                $closed = $this->dates();
                $this->here(fn () => $service->update($h, ['date' => $day, 'name' => 'y']));
                $this->assertSame($closed, $this->dates(), 'saved once more: '.$this->story());
                $this->moves($today, fn () => $this->here(fn () => $service->delete($h)));
                $this->assertSame($before, $this->dates(), "closed and opened $day: ".$this->story());
            } else {
                $holidays[] = $h;
            }
        } elseif ($n <= 11 && $holidays !== []) {
            $k = array_rand($holidays);
            $this->steps[] = 'open '.$holidays[$k]->date->toDateString();
            $this->moves($today, fn () => $this->here(fn () => $service->delete($holidays[$k])));
            unset($holidays[$k]);
        } elseif ($n === 12 && $enrolled !== []) {
            $e = $some();
            $inv = DB::table('invoices')->where('enrollment_id', $e->id)->where('balance', '>', 0)->where('status', '<>', 'void')->orderBy('id')->first();
            if ($inv !== null) {
                $this->attempt('pay', fn () => $this->here(fn () => app(PaymentService::class)->collect(Student::query()->find($e->student_id),
                    ['amount' => mt_rand(0, 1) ? $inv->balance : 50, 'method' => 'cash', 'mode' => 'auto', 'invoice_ids' => [$inv->id]], $this->owner)));
            }
        } elseif ($n === 13 && $enrolled !== []) {
            $e = $some();
            $to = $this->day($today, mt_rand(1, 10));
            $this->attempt("shift to $to", fn () => $this->here(fn () => app(ScheduleRebuilder::class)->shiftFrom($e, CarbonImmutable::parse($to), 'travelling')));
        } elseif ($n === 14 && $enrolled !== []) {
            $e = $some();
            $action = $e->status->value === 'frozen' ? 'rejoin' : 'freeze';
            $this->attempt($action, fn () => $this->here(fn () => app(LifecycleService::class)->apply($e, $action, ['effective_on' => $today, 'reason' => 'test'], $this->owner)));
        } elseif ($n === 15) {
            $this->steps[] = 'weekly off days';
            $this->moves($today, fn () => $this->here(fn () => $service->setWeeklyOff([[0], [0, 5], [0, 6]][mt_rand(0, 2)], null)));
        }
    }
})->with([7, 12, 21]);

trait HolidayRandomTestHelpers
{
    /** @var list<string> */
    private array $steps = [];

    private function story(): string
    {
        return "\n".implode("\n", $this->steps);
    }

    private function calm(int $seats): void
    {
        DB::table('rooms')->update(['capacity' => $seats]);
        DB::table('holidays')->where('company_id', $this->company->id)->delete();
    }

    private function day(string $day, int $n): string
    {
        return date('Y-m-d', strtotime("$day $n day"));
    }

    private function here(callable $do): mixed
    {
        return $this->as($this->branchA, $do);
    }

    private function attempt(string $step, callable $do): void
    {
        $this->steps[] = $step;
        try {
            $do();
        } catch (RuleViolation $x) {
            $this->steps[] = '  refused: '.$x->getMessage();
        }
    }

    /** @return array<string, string> run or invoice => its dates */
    private function dates(): array
    {
        return DB::table('enrollment_items')->orderBy('id')->get()->mapWithKeys(fn ($i) => ["run {$i->id}" => "{$i->starts_on} {$i->ends_on} {$i->status}"])->all()
            + DB::table('invoices')->orderBy('id')->get()->mapWithKeys(fn ($i) => ["invoice {$i->id}" => "{$i->issue_date} {$i->due_date}"])->all();
    }

    private function money(): string
    {
        return json_encode([DB::table('invoices')->orderBy('id')->get(['id', 'number', 'status', 'subtotal', 'discount_total', 'fine_total', 'total', 'paid_amount', 'balance']),
            DB::table('invoice_lines')->orderBy('id')->get(['id', 'amount']), DB::table('payments')->orderBy('id')->get(['id', 'amount'])]);
    }

    /** A calendar change: no amount changes, paid and finished things stay, and nobody becomes late through it. */
    private function moves(string $today, callable $change): void
    {
        $money = $this->money();
        $invoices = DB::table('invoices')->get()->keyBy('id');
        $done = fn () => json_encode(DB::table('enrollment_items')->where('status', 'done')->orderBy('id')->get(['id', 'starts_on', 'ends_on']));
        $finished = $done();
        $change();
        $this->assertSame([$money, $finished], [$this->money(), $done()], $this->story());
        $this->assertNotTrue(app(CalendarReschedule::class)->last?->failed, $this->story());
        foreach (DB::table('invoices')->get() as $i) {
            $old = $invoices[$i->id];
            if (in_array($old->status, ['paid', 'void'], true)) {
                $this->assertSame($old->due_date, $i->due_date, $this->story());
            }
            $this->assertFalse($old->due_date >= $today && $i->due_date < $today && $old->due_late_since === null, "made late {$old->due_date} to {$i->due_date}".$this->story());
        }
    }
}
