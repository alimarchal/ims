<?php

namespace Tests\Feature\Billing;

use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Messaging\MessageOutbox;
use App\Models\Student\Student;
use App\Services\Billing\BillingDocuments;
use App\Services\Billing\DocumentSharer;
use App\Services\Billing\PaymentService;
use App\Services\Enrollment\ScheduleGenerator;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/** "Send" menu (WhatsApp / e-mail / SMS) for invoices and receipts, signed expiring links, and the printed document standard. */
class DocumentShareTest extends BillingTestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        DefaultRoles::sync();
        Storage::fake('local');
    }

    /** @return array{Student, Invoice, Payment} */
    private function billed(): array
    {
        $s = $this->student();

        return $this->as($this->branchA, function () use ($s) {
            app(ScheduleGenerator::class)->create($s, $this->input(), $this->owner);
            $p = app(PaymentService::class)->collect($s, ['amount' => '700', 'method' => 'cash', 'mode' => 'auto'], $this->owner);
            $inv = Invoice::query()->where('student_id', $s->id)->whereNotNull('number')->where('balance', '>', 0)->orderBy('due_date')->firstOrFail();

            return [$s, $inv, $p];
        });
    }

    private function contact(Student $s, string $kind, string $value, array $opt): void
    {
        DB::table('contact_points')->insert(['id' => (string) Str::uuid7(), 'company_id' => $s->company_id, 'student_id' => $s->id, 'kind' => $kind, 'value' => $value,
            'is_primary' => true, 'is_active' => true, 'sms_opt_in' => $opt['sms'] ?? false, 'whatsapp_opt_in' => $opt['wa'] ?? false, 'email_opt_in' => $opt['email'] ?? false,
            'created_at' => now(), 'updated_at' => now()]);
    }

    public function test_whatsapp_link_carries_a_signed_expiring_download_and_the_link_serves_the_pdf(): void
    {
        [$s, $inv] = $this->billed();
        $this->contact($s, 'mobile', '+923001234567', ['wa' => true]);
        $cashier = $this->cashier('receptionist');

        $r = $this->actingAs($cashier)->postJson('/documents/invoice/'.$inv->id.'/send', ['channel' => 'whatsapp'])->assertOk()->assertJsonPath('mode', 'link');
        $this->assertStringStartsWith('https://wa.me/923001234567?text=', $r->json('url'));
        $text = urldecode(substr($r->json('url'), strlen('https://wa.me/923001234567?text=')));
        preg_match('#https?://\S+#', $text, $m);
        $link = $m[0];

        auth()->logout();
        $this->app['auth']->forgetGuards();
        $pdf = $this->get($link)->assertOk();
        $this->assertSame('application/pdf', $pdf->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', $pdf->getContent());

        $this->get(preg_replace('/signature=[0-9a-f]+/', 'signature=deadbeef', $link))->assertForbidden();
        $this->get(strtok($link, '?'))->assertForbidden();
        $this->travel(8)->days();
        $this->get($link)->assertForbidden();
    }

    public function test_every_channel_needs_the_contacts_opt_in(): void
    {
        [$s, , $p] = $this->billed();
        $this->contact($s, 'mobile', '+923001234567', ['sms' => true]);   // sms yes, whatsapp no
        $cashier = $this->cashier('receptionist');

        $this->actingAs($cashier)->postJson('/documents/receipt/'.$p->id.'/send', ['channel' => 'whatsapp'])->assertStatus(422)->assertJsonPath('reason', 'no_consent');
        $this->actingAs($cashier)->postJson('/documents/receipt/'.$p->id.'/send', ['channel' => 'email'])->assertStatus(422)->assertJsonPath('reason', 'no_consent');
        $sms = $this->actingAs($cashier)->postJson('/documents/receipt/'.$p->id.'/send', ['channel' => 'sms'])->assertOk()->assertJsonPath('mode', 'link');
        $this->assertStringStartsWith('sms:+923001234567', $sms->json('url'));
    }

    public function test_email_is_queued_with_the_pdf_attached(): void
    {
        [$s, $inv] = $this->billed();
        $this->contact($s, 'email', 'parent@example.com', ['email' => true]);

        $this->actingAs($this->cashier('receptionist'))->postJson('/documents/invoice/'.$inv->id.'/send', ['channel' => 'email'])->assertOk()->assertJsonPath('mode', 'queued')->assertJsonPath('to', 'parent@example.com');

        $row = $this->as($this->branchA, fn () => MessageOutbox::query()->where('channel', 'email')->where('to_address', 'parent@example.com')->latest('created_at')->firstOrFail());
        $this->assertSame('queued', (string) ($row->status->value ?? $row->status));
        $this->assertSame('parent@example.com', $row->to_address);
        $this->assertStringContainsString('Download', (string) $row->body);
        Storage::disk('local')->assertExists($row->attachment_path);
        $this->assertStringStartsWith('%PDF', (string) Storage::disk('local')->get($row->attachment_path));
    }

    public function test_permissions_and_branch_isolation_and_unissued_invoice(): void
    {
        [$s, $inv, $p] = $this->billed();
        $this->contact($s, 'mobile', '+923001234567', ['wa' => true]);

        $teacher = $this->staff($this->company, ['teacher'], [$this->branchA]);
        $this->actingAs($teacher)->postJson('/documents/invoice/'.$inv->id.'/send', ['channel' => 'whatsapp'])->assertForbidden();
        $other = $this->cashier('branch_manager', $this->branchB);
        $this->actingAs($other)->postJson('/documents/invoice/'.$inv->id.'/send', ['channel' => 'whatsapp'])->assertNotFound();
        $this->actingAs($other)->postJson('/documents/receipt/'.$p->id.'/send', ['channel' => 'whatsapp'])->assertNotFound();
        $this->actingAs($this->cashier('receptionist'))->postJson('/documents/invoice/'.$inv->id.'/send', ['channel' => 'carrier-pigeon'])->assertUnprocessable();
    }

    public function test_documents_are_pdfa_with_metadata_header_footer_and_unchanged_numbers(): void
    {
        [$s, $inv, $p] = $this->billed();
        $this->as($this->branchA, fn () => \App\Models\Platform\Setting::put('billing.document_footer', 'Fees are non-refundable after 7 days.', 'billing'));
        $docs = $this->as($this->branchA, fn () => [
            'invoice' => app(BillingDocuments::class)->invoice($inv),
            'receipt' => app(BillingDocuments::class)->receipt($p),
            'statement' => app(BillingDocuments::class)->statement($s),
            'invoice-bw' => app(BillingDocuments::class)->invoice($inv, true),
        ]);

        foreach ($docs as $name => $bytes) {
            $f = tempnam(sys_get_temp_dir(), 'bd').'.pdf';
            file_put_contents($f, $bytes);
            $info = (string) shell_exec('pdfinfo '.escapeshellarg($f).' 2>&1');
            $text = (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' - 2>&1');
            $this->assertStringContainsString('Metadata Stream: yes', $info, "$name is PDF/A");
            $this->assertStringContainsString('Author:          Moon Test', $info, $name);
            $this->assertStringContainsString('Page 1 of 1', $text, "$name has page numbers");
            $this->assertStringContainsString('Fees are non-refundable after 7 days.', $text, "$name carries the footer note");
            $this->assertStringContainsString('Computer generated document', $text, $name);
            unlink($f);
        }

        $text = fn (string $bytes) => (function () use ($bytes) {
            $f = tempnam(sys_get_temp_dir(), 'bt').'.pdf';
            file_put_contents($f, $bytes);
            $t = (string) shell_exec('pdftotext -layout '.escapeshellarg($f).' - 2>&1');
            unlink($f);

            return $t;
        })();
        $this->assertStringContainsString(number_format((float) $inv->total, 2), $text($docs['invoice']), 'invoice total is printed unchanged');
        $this->assertStringContainsString(number_format((float) $p->amount, 2), $text($docs['receipt']), 'receipt amount is printed unchanged');
        $this->assertStringContainsString('Balance in words', $text($docs['statement']));
    }
}
