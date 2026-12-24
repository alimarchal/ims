<?php

namespace Tests\Feature\Billing;

use App\Models\Billing\Payment;
use App\Models\Billing\PaymentAttachment;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Services\Students\StudentFiles;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Storage;

uses(PaymentAttachmentTestHelpers::class);

beforeEach(fn () => Storage::fake(StudentFiles::diskName()));

test('a proof is stored privately, shown on the receipt and streamed only to its branch', function () {
    $p = $this->payment();
    $other = $this->payment();
    $cashier = $this->cashier();
    $id = $this->actingAs($cashier)->post("/payments/{$p->id}/attachments", ['file' => UploadedFile::fake()->image('slip.jpg', 200, 200)], ['Accept' => 'application/json'])
        ->assertCreated()->json('id');

    $a = $this->as($this->branchA, fn () => PaymentAttachment::query()->findOrFail($id));
    $this->assertSame('slip.jpg', $a->original_name);
    Storage::disk($a->disk)->assertExists($a->path);

    $res = $this->actingAs($cashier)->get("/payments/{$p->id}/attachments/{$id}")->assertOk()->assertHeader('X-Content-Type-Options', 'nosniff');
    $this->assertStringContainsString('no-store', (string) $res->headers->get('Cache-Control'));

    $this->actingAs($this->cashier('receptionist', $this->branchB))->get("/payments/{$p->id}/attachments/{$id}")->assertNotFound();
    $this->actingAs($cashier)->get("/payments/{$other->id}/attachments/{$id}")->assertNotFound();
});

test('wrong types and big files are refused', function () {
    $p = $this->payment();
    $cashier = $this->cashier();
    foreach ([UploadedFile::fake()->create('run.exe', 10, 'application/x-msdownload'), UploadedFile::fake()->create('big.pdf', 5200, 'application/pdf')] as $file) {
        $this->actingAs($cashier)->post("/payments/{$p->id}/attachments", ['file' => $file], ['Accept' => 'application/json'])->assertUnprocessable()->assertJsonValidationErrors('file');
    }
    $this->assertSame(0, $this->as($this->branchA, fn () => PaymentAttachment::query()->count()));
});

test('list filters narrow receipts, invoices and enrolments and ignore garbage', function () {
    $this->payment();
    $owner = $this->owner;
    $mgr = $this->cashier('branch_manager');
    $total = fn (string $url, string $prop) => $this->actingAs($mgr)->get($url)->assertOk()->viewData('page')['props'][$prop]['meta']['total'];

    $this->assertSame(1, $total('/payments?filter[attachment]=no&filter[amount_min]=500', 'payments'));
    $this->assertSame(0, $total('/payments?filter[attachment]=yes', 'payments'));
    $this->assertSame(1, $total('/payments?filter[cashier]='.$owner->uuid, 'payments'));
    $this->assertSame(1, $total('/payments?filter[from]=nonsense&filter[amount_max]=abc', 'payments'));
    $this->assertSame(4, $total('/invoices?filter[program]='.$this->program->id, 'invoices'));
    $this->assertSame(0, $total('/invoices?filter[discounted]=1', 'invoices'));
    $this->assertSame(1, $total('/enrollments?filter[discount]=none&filter[pace]='.$this->regular->id, 'enrollments'));
    $this->assertSame(0, $total('/enrollments?filter[discount]=manual', 'enrollments'));
});

trait PaymentAttachmentTestHelpers
{
    private function payment(): Payment
    {
        $s = $this->student();

        return $this->as($this->branchA, function () use ($s) {
            app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner);

            return app(PaymentService::class)->collect($s, ['amount' => '500', 'method' => 'cash', 'mode' => 'auto', 'include_scheduled' => true], $this->owner);
        });
    }
}
