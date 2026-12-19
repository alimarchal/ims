<?php

namespace Tests\Feature\Billing;

use App\Events\Students\StudentTransferred;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;

class TransferTest extends BillingTestCase
{
    public function test_unissued_schedule_moves_to_the_new_branch_and_issued_invoices_stay(): void
    {
        $s = $this->student();
        $old = $this->as($this->branchA, function () use ($s) {
            $e = app(ScheduleGenerator::class)->create($s, $this->input(['joining_date' => '2027-03-15']), $this->owner);
            // pays the admission fee + 300 advance (sits on the scheduled course invoice)
            app(PaymentService::class)->collect($s, ['amount' => '800', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner);

            return $e;
        });

        DB::table('students')->where('id', $s->id)->update(['branch_id' => $this->branchB->id]);
        event(new StudentTransferred($s->id, $this->branchA->id, $this->branchB->id, $this->company->id, $this->branchB->id));

        $this->as($this->branchA, function () use ($old, $s) {
            $this->assertSame('transferred', $old->fresh()->status->value);
            $left = Invoice::query()->where('student_id', $s->id)->get();
            $this->assertCount(1, $left, 'only the issued admission invoice stays at the old branch');
            $this->assertSame('paid', $left[0]->status->value);
            $this->assertSame('300.00', app(PaymentService::class)->credit($s), 'the advance returns to credit at the old branch');
        });

        $this->as($this->branchB, function () use ($s) {
            $new = Enrollment::query()->where('student_id', $s->id)->with('items')->firstOrFail();
            $this->assertCount(2, $new->items);
            $this->assertNull($new->items[0]->room_id, 'the new branch assigns a seat');
            $invoices = Invoice::query()->where('student_id', $s->id)->orderBy('due_date')->get();
            $this->assertCount(3, $invoices, 'two courses + certificate, no second admission fee');
            $this->assertSame(['scheduled', 'scheduled', 'scheduled'], $invoices->map(fn ($i) => $i->status->value)->all());
            $this->assertSame('2027-03-15', $invoices[0]->due_date->toDateString());
        });
    }
}
