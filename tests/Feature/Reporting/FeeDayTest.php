<?php

use App\Models\Student\Student;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

uses(FeeDayTestHelpers::class);

/*
 | Daily fee print: on Monday 2027-03-01 Ali (09:00) and Bilal (10:00) have their admission + first tuition invoice due; Ali pays.
 | Bilal agreed to WhatsApp, Ali to nothing.
 */
beforeEach(function () {
    DefaultRoles::sync();
    $this->ali = $this->student(first: 'Ali');
    $this->bilal = $this->student(first: 'Bilal');
    $this->enrol($this->ali, []);
    $this->enrol($this->bilal, ['slot_id' => $this->slots[1]->id]);
    $this->as($this->branchA, fn () => app(PaymentService::class)->collect($this->ali, ['amount' => '1500', 'method' => 'cash', 'mode' => 'auto'], $this->owner));
    DB::table('contact_points')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $this->bilal->id, 'kind' => 'mobile',
        'value' => '+923001234567', 'is_primary' => true, 'sms_opt_in' => false, 'whatsapp_opt_in' => true, 'email_opt_in' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
});

test('the day lists invoices due and receipts by class hour with totals', function () {
    $p = $this->actingAs($this->cashier())->get('/reporting/fee-day?filter[date]=2027-03-01')->assertOk()->viewData('page')['props'];
    $rows = collect($p['rows']);

    expect($rows->where('type', 'receipt'))->toHaveCount(1)
        ->and($rows->where('type', 'invoice')->pluck('student')->unique()->sort()->values()->all())->toBe(['Ali Khan', 'Bilal Khan'])
        ->and($rows->first()['hour'])->toBe('09:00')                          // ordered by hour
        ->and(array_column($p['hours'], 'hour'))->toBe(['09:00', '10:00'])
        ->and($p['totals']['received'])->toBe('1500.00')
        ->and($p['totals']['receipts'])->toBe(1);

    $ten = $this->actingAs($this->cashier())->get('/reporting/fee-day?filter[date]=2027-03-01&filter[hour]=10:00')->viewData('page')['props']['rows'];
    expect(array_unique(array_column($ten, 'student')))->toBe(['Bilal Khan']);
    $paid = $this->actingAs($this->cashier())->get('/reporting/fee-day?filter[date]=2027-03-01&filter[kind]=paid')->viewData('page')['props']['rows'];
    expect(array_column($paid, 'type'))->toBe(['receipt']);
});

test('print all makes one multi page pdf in hour order, thermal and the day list too', function () {
    $count = count($this->actingAs($this->owner)->get('/reporting/fee-day?filter[date]=2027-03-01')->viewData('page')['props']['rows']);
    $pdf = $this->actingAs($this->owner)->get('/reporting/fee-day/print?filter[date]=2027-03-01&docs=all&format=a4')->assertOk()->assertHeader('content-type', 'application/pdf');
    $pages = preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent());
    expect($pages)->toBeGreaterThanOrEqual($count);

    $this->actingAs($this->owner)->get('/reporting/fee-day/print?filter[date]=2027-03-01&docs=receipts&format=thermal')->assertOk();
    $this->actingAs($this->owner)->get('/reporting/fee-day/list?filter[date]=2027-03-01')->assertOk()->assertHeader('content-type', 'application/pdf');
    $this->actingAs($this->owner)->get('/reporting/fee-day/print?filter[date]=2027-02-01')->assertStatus(422);
});

test('a prepared 80 mm print holds one page for every chosen document, invoices included', function () {
    $rows = $this->actingAs($this->owner)->get('/reporting/fee-day?filter[date]=2027-03-01')->viewData('page')['props']['rows'];
    $ids = array_column($rows, 'id');
    // hundreds of ids travel in the body, not in the link
    $many = [...$ids, ...array_map(fn () => (string) Str::uuid7(), range(1, 250))];
    $body = ['docs' => 'all', 'format' => 'thermal', 'ids' => $many, 'filter' => ['date' => '2027-03-01']];

    $job = $this->actingAs($this->owner)->postJson('/reporting/fee-day/print', $body)->assertOk()->assertJsonPath('documents', count($ids))->json();
    expect(strlen($job['url']))->toBeLessThan(200);
    $pdf = $this->actingAs($this->owner)->get($job['url'])->assertOk()->assertHeader('content-type', 'application/pdf');
    expect(preg_match_all('/\/Type\s*\/Page[^s]/', $pdf->getContent()))->toBe(count($ids));

    // the link belongs to the user who prepared it
    $this->actingAs($this->cashier())->get($job['url'])->assertStatus(410);
    $this->travel(31)->minutes();
    $this->actingAs($this->owner)->get($job['url'])->assertStatus(410);
});

test('send previews consent and queues only for students who agreed', function () {
    $preview = $this->actingAs($this->owner)->postJson('/reporting/fee-day/send', ['channel' => 'whatsapp', 'filter' => ['date' => '2027-03-01'], 'preview' => true])->assertOk()->json();
    $bilalDocs = count(array_filter($this->actingAs($this->owner)->get('/reporting/fee-day?filter[date]=2027-03-01')->viewData('page')['props']['rows'], fn ($r) => $r['student'] === 'Bilal Khan'));
    expect($preview['reachable'])->toBe($bilalDocs)->and($preview['no_consent'])->toBe($preview['documents'] - $bilalDocs);

    $sent = $this->actingAs($this->owner)->postJson('/reporting/fee-day/send', ['channel' => 'whatsapp', 'filter' => ['date' => '2027-03-01']])->assertOk()->json();
    expect($sent['queued'])->toBe($bilalDocs);
    $queued = DB::table('message_outbox')->where('company_id', $this->company->id)->where('status', 'queued')->count();
    expect($queued)->toBe($bilalDocs);

    // the same documents are never queued twice
    $this->actingAs($this->owner)->postJson('/reporting/fee-day/send', ['channel' => 'whatsapp', 'filter' => ['date' => '2027-03-01']])->assertOk();
    expect(DB::table('message_outbox')->where('company_id', $this->company->id)->where('status', 'queued')->count())->toBe($bilalDocs);
});

test('permissions and branch isolation', function () {
    $this->actingAs($this->cashier('receptionist'))->postJson('/reporting/fee-day/send', ['channel' => 'sms', 'filter' => ['date' => '2027-03-01'], 'preview' => true])->assertForbidden();
    $this->actingAs($this->staff($this->company, ['teacher'], [$this->branchA]))->get('/reporting/fee-day')->assertForbidden();

    $b = $this->actingAs($this->cashier('receptionist', $this->branchB))->get('/reporting/fee-day?filter[date]=2027-03-01&filter[branch]='.$this->branchA->id)->assertOk()->viewData('page')['props'];
    expect($b['rows'])->toBe([]);
    $this->actingAs($this->cashier('accountant', $this->branchB))->get('/reporting/fee-day/print?filter[date]=2027-03-01')->assertStatus(422);
});

trait FeeDayTestHelpers
{
    private Student $ali;

    private Student $bilal;

    private function enrol(Student $s, array $extra): void
    {
        $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($s, $this->input($extra), $this->owner));
    }
}
