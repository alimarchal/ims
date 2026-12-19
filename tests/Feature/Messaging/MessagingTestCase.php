<?php

namespace Tests\Feature\Messaging;

use App\Models\Branch;
use App\Models\Company;
use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Schema\SchemaTestCase;

/** Real PostgreSQL. Builds an institute with the catalogue, students with contact points and invoices through plain inserts. */
abstract class MessagingTestCase extends SchemaTestCase
{
    /** @return array{company: Company, branch: Branch, owner: User} */
    protected function setupInstitute(string $name = 'Msg Institute'): array
    {
        return $this->institute($name);
    }

    /** @param  array{sms?: bool, whatsapp?: bool, email?: bool}  $optIn */
    protected function makeStudent(Company $company, Branch $branch, string $first = 'Ayesha', array $optIn = ['whatsapp' => true, 'email' => true], string $statusCode = 'active', ?string $phone = '+923001234567'): Student
    {
        $id = (string) Str::uuid7();
        DB::table('students')->insert([
            'id' => $id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'admission_no' => 'A-'.Str::random(6), 'first_name' => $first, 'last_name' => 'Khan',
            'gender' => 'female', 'dob' => '2005-01-01', 'status_id' => $this->idOf('student_statuses', $company->id, $statusCode), 'admitted_on' => now()->toDateString(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        if ($phone !== null) {
            $this->contact($company, $id, 'mobile', $phone, $optIn['sms'] ?? false, $optIn['whatsapp'] ?? false, false, true);
        }
        $this->contact($company, $id, 'email', strtolower($first.'.'.Str::random(4)).'@example.test', false, false, $optIn['email'] ?? false, true);

        return $this->as($company, $branch, fn () => Student::query()->findOrFail($id));
    }

    protected function contact(Company $company, string $studentId, string $kind, string $value, bool $sms, bool $wa, bool $email, bool $primary, string $col = 'student_id'): void
    {
        DB::table('contact_points')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $company->id, 'student_id' => $col === 'student_id' ? $studentId : null, 'guardian_id' => $col === 'guardian_id' ? $studentId : null,
            'kind' => $kind, 'value' => $value, 'is_primary' => $primary, 'sms_opt_in' => $sms, 'whatsapp_opt_in' => $wa, 'email_opt_in' => $email, 'is_active' => true,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    protected function makeInvoice(Company $company, Branch $branch, Student $student, CarbonImmutable $due, float $amount = 3000, string $status = 'issued'): string
    {
        $id = (string) Str::uuid7();
        DB::table('invoices')->insert([
            'id' => $id, 'company_id' => $company->id, 'branch_id' => $branch->id, 'number' => $status === 'scheduled' ? null : 'T-'.Str::random(6), 'student_id' => $student->id,
            'issue_date' => $due->subDays(10)->toDateString(), 'due_date' => $due->toDateString(), 'status' => $status, 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('invoice_lines')->insert([
            'id' => (string) Str::uuid7(), 'company_id' => $company->id, 'invoice_id' => $id, 'fee_type_id' => DB::table('fee_types')->where('company_id', $company->id)->value('id'),
            'description' => 'Tuition', 'qty' => 1, 'unit_amount' => $amount, 'discount_amount' => 0, 'sort' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $id;
    }

    protected function rule(Company $company, string $event, int $offset, array $channels, ?string $branchId = null, bool $active = true): string
    {
        $id = (string) Str::uuid7();
        DB::table('reminder_rules')->insert(['id' => $id, 'company_id' => $company->id, 'branch_id' => $branchId, 'event' => $event, 'offset_days' => $offset,
            'template_key' => $event === 'fee_due' ? 'fee_due_soon' : $event, 'send_time' => '00:00', 'is_active' => $active, 'created_at' => now(), 'updated_at' => now()]);
        foreach ($channels as $c) {
            DB::table('reminder_rule_channels')->insert(['id' => (string) Str::uuid7(), 'company_id' => $company->id, 'reminder_rule_id' => $id, 'channel' => $c, 'created_at' => now(), 'updated_at' => now()]);
        }

        return $id;
    }

    /** Prevent the lazy default rules (a test that wants its own rules calls this first). */
    protected function noDefaultRules(Company $company): void
    {
        Setting::put('messaging.defaults_seeded', true, 'messaging', null, $company->id);
    }
}
