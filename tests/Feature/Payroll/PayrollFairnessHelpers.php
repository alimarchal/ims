<?php

namespace Tests\Feature\Payroll;

use App\Models\Academic\EnrollmentItem;
use App\Models\Payroll\PayrollProfile;
use App\Models\Payroll\PayrollRun;
use App\Models\User;
use App\Services\Payroll\PayrollRunService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

trait PayrollFairnessHelpers
{
    /** A teacher with a fee share (and more). @param list<array<string, mixed>> $more @return array{User, PayrollProfile} */
    protected function teacherOn(string $percent, array $more = []): array
    {
        $t = $this->teacher($this->branchA);
        $p = $this->profile($this->branchA, $t);
        $this->saveSetup($p, [$this->c('fee_share', ['percent' => $percent]), ...$more]);

        return [$t, $p];
    }

    protected function approve(string $month): PayrollRun
    {
        return app(PayrollRunService::class)->post($this->newRun($this->branchA, $month), $this->owner);
    }

    /** The class has another teacher from now on. */
    protected function teach(EnrollmentItem $item, User $teacher): void
    {
        DB::table('enrollment_items')->where('id', $item->id)->update(['teacher_id' => $teacher->id, 'updated_at' => now()]);
    }

    protected function coTeacher(EnrollmentItem $item, User $teacher): void
    {
        DB::table('enrollment_item_teachers')->insert(['id' => (string) Str::uuid7(), 'company_id' => $this->company->id, 'enrollment_item_id' => $item->id,
            'teacher_id' => $teacher->id, 'role' => 'assistant', 'created_at' => now(), 'updated_at' => now()]);
    }

    protected function discount(string $invoiceId, string $amount): void
    {
        DB::table('invoice_lines')->where('invoice_id', $invoiceId)->whereNotNull('enrollment_item_id')->update(['discount_amount' => $amount, 'updated_at' => now()]);
    }

    /** Fee and share of one bill in a payroll. @return list<array{string, string}> */
    protected function shares(PayrollRun $run, PayrollProfile $p, string $invoiceId): array
    {
        return DB::table('payroll_share_basis')->where('run_id', $run->id)->where('profile_id', $p->id)->where('invoice_id', $invoiceId)->orderBy('source_key')
            ->get(['fee_amount', 'share_amount'])->map(fn ($r) => [$r->fee_amount, $r->share_amount])->all();
    }
}
