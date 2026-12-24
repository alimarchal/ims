<?php

namespace Tests\Feature\Billing;

use App\Events\Students\StudentTransferred;
use App\Models\Billing\Invoice;
use App\Models\Student\Student;
use App\Services\Enrollment\ScheduleGenerator;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

// A student left branch A for branch B with an unpaid invoice: branch A keeps that invoice and must be able to work with it,
// but sees only the student's name and admission no.
beforeEach(function () {
    $this->moved = $this->student();
    $this->as($this->branchA, fn () => app(ScheduleGenerator::class)->create($this->moved, $this->input(['joining_date' => '2027-03-01']), $this->owner));
    $this->as($this->branchA, fn () => DB::table('contact_points')->where('student_id', $this->moved->id)->delete());
    DB::table('contact_points')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'student_id' => $this->moved->id, 'kind' => 'mobile',
        'value' => '+923009998877', 'is_primary' => true, 'sms_opt_in' => true, 'whatsapp_opt_in' => true, 'email_opt_in' => false, 'is_active' => true, 'created_at' => now(), 'updated_at' => now()]);
    $this->invoice = $this->as($this->branchA, fn () => Invoice::query()->where('student_id', $this->moved->id)->where('status', 'issued')->firstOrFail());
    DB::table('students')->where('id', $this->moved->id)->update(['branch_id' => $this->branchB->id]);
    event(new StudentTransferred($this->moved->id, $this->branchA->id, $this->branchB->id, $this->company->id, $this->branchB->id));
    $this->desk = $this->cashier('branch_manager');
    $this->travelTo('2027-03-20 10:00');
});

test('search finds the moved student in the lists of the old branch and shows no phone number', function () {
    $no = $this->moved->admission_no;
    foreach (['/enrollments', '/invoices', '/billing/defaulters'] as $url) {
        $rows = json_encode($this->actingAs($this->desk)->get("{$url}?filter[q]={$no}")->assertOk()->viewData('page')['props']);
        expect($rows)->toContain('Khan')->not->toContain('3009998877');
    }
    $desk = json_encode($this->actingAs($this->desk)->get("/collections?q={$no}")->assertOk()->viewData('page')['props']);
    expect($desk)->toContain('Khan')->not->toContain('3009998877');
    foreach (['/dashboard', '/reports/defaulters', '/reporting/fee-day?filter[date]=2027-03-01', "/invoices/{$this->invoice->id}"] as $url) {
        expect($this->actingAs($this->desk)->get($url)->assertOk()->getContent())->not->toContain('3009998877');
    }
});

test('the old branch opens the statement and collects what it is owed', function () {
    $id = $this->moved->id;
    $this->actingAs($this->desk)->get("/billing/students/{$id}/statement")->assertOk()->assertSee($this->moved->admission_no);
    $this->actingAs($this->desk)->get("/payments/collect?student={$id}")->assertOk()->assertSee($this->moved->admission_no);
    $this->actingAs($this->desk)->post('/payments', ['student_id' => $id, 'amount' => '100', 'method' => 'cash', 'mode' => 'auto', 'idempotency_key' => (string) Str::uuid7()])->assertSessionHasNoErrors();
    expect(DB::table('payments')->where('student_id', $id)->value('branch_id'))->toBe($this->branchA->id);
    $this->actingAs($this->desk)->post('/collections/promises', ['student_id' => $id, 'amount' => '100', 'promised_date' => '2027-03-25'])->assertSessionHasNoErrors();
    expect(DB::table('fee_promises')->where('student_id', $id)->value('branch_id'))->toBe($this->branchA->id);
});

test('messages to a moved student are refused with a reason, never sent', function () {
    $this->actingAs($this->desk)->postJson("/documents/invoice/{$this->invoice->id}/send", ['channel' => 'whatsapp'])->assertStatus(422)->assertJsonPath('reason', 'student_elsewhere');
    $this->actingAs($this->desk)->postJson("/billing/defaulters/{$this->moved->id}/remind")->assertStatus(422)->assertJsonPath('reason', 'student_elsewhere');

    $body = ['channel' => 'whatsapp', 'filter' => ['date' => '2027-03-01']];
    $preview = $this->actingAs($this->desk)->postJson('/reporting/fee-day/send', $body + ['preview' => true])->assertOk()->assertJsonPath('reachable', 0)->json();
    expect($preview['no_consent'])->toBeGreaterThan(0);
    expect(DB::table('message_outbox')->where('company_id', $this->company->id)->count())->toBe(0);
});

test('the profile stays closed and says why; a stranger of another branch is simply not found', function () {
    $stranger = $this->student($this->branchB, 'Zarak');
    $this->actingAs($this->desk)->get("/students/{$this->moved->id}")->assertNotFound()->assertSee('is now in another branch')->assertDontSee('3009998877');
    $this->actingAs($this->desk)->get("/students/{$this->moved->id}/edit")->assertNotFound();

    $this->actingAs($this->desk)->get("/students/{$stranger->id}")->assertNotFound()->assertDontSee('Zarak')->assertDontSee('another branch');
    $this->actingAs($this->desk)->get("/billing/students/{$stranger->id}/statement")->assertNotFound();
    $this->actingAs($this->desk)->post('/collections/promises', ['student_id' => $stranger->id, 'amount' => '100', 'promised_date' => '2027-03-25'])->assertNotFound();
});

test('who may work in the other branch is offered to switch to it', function () {
    $this->actingAs($this->owner)->post('/branch/switch', ['branch_id' => $this->branchA->id]);
    $this->actingAs($this->owner)->get('/dashboard');
    $this->actingAs($this->owner)->get("/students/{$this->moved->id}")->assertNotFound()->assertSee($this->branchB->name);
});

test('switching branch on an open record leads to the list of the new branch', function () {
    $this->actingAs($this->owner)->post('/branch/switch', ['branch_id' => $this->branchA->id]);
    $this->actingAs($this->owner)->get("/invoices/{$this->invoice->id}")->assertOk();

    $this->actingAs($this->owner)->from("/invoices/{$this->invoice->id}")->post('/branch/switch', ['branch_id' => $this->branchB->id])->assertRedirect("/invoices/{$this->invoice->id}");
    $this->actingAs($this->owner)->get("/invoices/{$this->invoice->id}")->assertRedirect('/invoices');
    $this->actingAs($this->owner)->get('/invoices')->assertOk();
    $this->actingAs($this->owner)->get("/invoices/{$this->invoice->id}")->assertNotFound();
});
