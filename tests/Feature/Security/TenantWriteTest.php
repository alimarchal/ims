<?php

namespace Tests\Feature\Security;

use App\Models\User;
use Illuminate\Support\Facades\DB;

/** Writes with VALID payloads against another institute's / another branch's records: refused, and nothing changes. */
class TenantWriteTest extends SecurityTestCase
{
    public function test_valid_writes_on_foreign_records_are_refused_and_change_nothing(): void
    {
        $this->world(4);
        $p = $this->params;
        $foreignStatus = fn (User $u) => DB::table('student_statuses')->where('company_id', $u->company_id)->where('code', 'frozen')->value('id');
        $actors = [
            'other institute' => $this->otherOwner,
            'other branch manager' => $this->member('branch_manager', $this->gd),
            'other branch accountant' => $this->member('accountant', $this->gd),
        ];
        $before = [
            DB::table('students')->where('id', $p['student'])->first(),
            DB::table('student_notes')->where('id', $p['note'])->first(),
            DB::table('invoices')->where('id', $p['invoice'])->value('status'),
            DB::table('payments')->where('id', $p['payment'])->value('status'),
            DB::table('student_documents')->where('id', $p['document'])->exists(),
        ];

        foreach ($actors as $who => $u) {
            $writes = [
                ['POST', "/students/{$p['student']}/status", ['status_id' => $foreignStatus($u), 'reason' => 'probe probe']],
                ['PUT', "/students/{$p['student']}/notes/{$p['note']}", ['body' => 'rewritten by '.$who]],
                ['DELETE', "/students/{$p['student']}/notes/{$p['note']}", []],
                ['DELETE', "/students/{$p['student']}/documents/{$p['document']}", []],
                ['DELETE', "/students/{$p['student']}", ['reason' => 'probe probe']],
                ['POST', "/invoices/{$p['invoice']}/void", ['reason' => 'probe probe']],
                ['POST', "/payments/{$p['payment']}/void", ['reason' => 'probe probe']],
                ['POST', "/accounting/vouchers/{$p['voucher']}/reverse", ['reason' => 'probe probe']],
            ];

            foreach ($writes as [$method, $url, $data]) {
                $this->flushSession();
                $res = $this->actingAs($u)->hit($method, $url, $data);
                $status = $res->getStatusCode();
                // 422 / redirect-with-errors would mean validation ran first; the record must stay hidden: 403 or 404 only
                $this->assertContains($status, [403, 404], "{$who}: {$method} {$url} -> {$status}");
            }
        }

        $after = [
            DB::table('students')->where('id', $p['student'])->first(),
            DB::table('student_notes')->where('id', $p['note'])->first(),
            DB::table('invoices')->where('id', $p['invoice'])->value('status'),
            DB::table('payments')->where('id', $p['payment'])->value('status'),
            DB::table('student_documents')->where('id', $p['document'])->exists(),
        ];
        $this->assertEquals($before, $after);
    }
}
