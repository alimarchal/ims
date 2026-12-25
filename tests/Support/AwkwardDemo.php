<?php

namespace Tests\Support;

use App\Models\Branch;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Certificates\Special\SpecialCertificateIssuer;
use App\Services\Payroll\PayrollRunService;
use App\Services\Payroll\PayrollStaffService;
use App\Services\Promotions\CouponService;
use App\Services\Promotions\OfferService;
use App\Services\Students\StudentService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;

/**
 * The records that break pages, added to the demo institute (DemoSeeder): a student who moved MAIN -> GD with invoices left behind, an
 * archived student, switched-off catalog entries, a teacher without classes, an empty branch, a removed teacher; plus one row of every
 * record type that has its own page.
 */
final class AwkwardDemo
{
    /** @var array<string, array<string, string>> branch code => route parameter => id */
    public array $ids = [];

    public Branch $empty;

    public string $movedId;

    public string $archivedId;

    private string $company;

    public function __construct(private readonly Branch $main, private readonly Branch $gd, private readonly User $owner)
    {
        $this->company = $main->company_id;
    }

    public function build(): self
    {
        $this->empty = app(CurrentTenant::class)->withoutTenancy(function () {
            $b = new Branch;
            $b->forceFill(['company_id' => $this->company, 'code' => 'EMPTY', 'name' => 'Empty Campus', 'is_main' => false, 'is_active' => true])->save();

            return $b;
        });
        $idle = $this->user('idle.teacher@demo.test', 'Idle Teacher', $this->main);
        $idle->assignRole('teacher');

        // every branch-owned record type once per branch, before anything is moved or switched off
        foreach ([$this->main, $this->gd] as $b) {
            $this->ids[$b->code] = $this->records($b);
        }

        // a student with an unpaid invoice moves away; another one is archived
        $moved = DB::table('invoices')->where('branch_id', $this->main->id)->whereIn('status', ['issued', 'partial'])->orderBy('due_date')->value('student_id')
            ?? DB::table('invoices')->where('branch_id', $this->main->id)->orderBy('id')->value('student_id');
        $this->movedId = $moved;
        $this->ids[$this->main->code] = [...$this->ids[$this->main->code], ...$this->documents($this->main, $moved)];
        $this->as($this->main, fn () => app(StudentService::class)->transfer(Student::query()->findOrFail($moved), $this->gd->id, now()->toDateString(), 'Family moved', $this->owner));

        $this->archivedId = DB::table('payments')->where('branch_id', $this->gd->id)->where('student_id', '!=', $moved)->orderBy('id')->value('student_id');
        $this->ids[$this->gd->code] = [...$this->ids[$this->gd->code], ...$this->documents($this->gd, $this->archivedId)];
        DB::table('students')->where('id', $this->archivedId)->update(['deleted_at' => now()]);

        // the catalog entries those documents use are switched off, their teacher left
        foreach ([$moved, $this->archivedId] as $student) {
            $e = DB::table('enrollments')->where('student_id', $student)->first();
            DB::table('programs')->where('id', $e->program_id)->update(['is_active' => false]);
            DB::table('pace_plans')->where('id', $e->pace_plan_id)->update(['is_active' => false]);
        }
        $left = DB::table('enrollment_items')->whereNotNull('teacher_id')->orderBy('id')->value('teacher_id');
        DB::table('users')->where('id', $left)->update(['is_active' => false, 'deleted_at' => now()]);
        foreach ([$this->main, $this->gd] as $b) {
            $room = DB::table('enrollment_items as i')->join('rooms as r', 'r.id', '=', 'i.room_id')->where('r.branch_id', $b->id)->orderBy('i.id')->value('r.id');
            DB::table('rooms')->where('id', $room)->update(['is_active' => false]);
            $slot = DB::table('time_slots')->where('branch_id', $b->id)->orderBy('id')->value('id');
            DB::table('time_slots')->where('id', $slot)->update(['is_active' => false]);
        }
        DB::table('discount_schemes')->where('company_id', $this->company)->update(['is_active' => false]);
        DB::table('fee_types')->where('company_id', $this->company)->where('code', 'diploma')->update(['is_active' => false]);

        return $this;
    }

    public function user(string $email, string $name, Branch $branch): User
    {
        $u = new User;
        $u->forceFill(['name' => $name, 'email' => $email, 'password' => Hash::make('password'), 'company_id' => $this->company,
            'default_branch_id' => $branch->id, 'is_active' => true, 'email_verified_at' => now(), 'password_changed_at' => now()])->save();
        $u->syncBranches([$branch->id]);

        return $u;
    }

    private function as(Branch $b, callable $fn): mixed
    {
        return app(CurrentTenant::class)->runAs($this->company, $b->id, $fn);
    }

    /** @param array<string, mixed> $row */
    private function insert(string $table, array $row): string
    {
        $row += ['id' => (string) Str::uuid7(), 'company_id' => $this->company, 'created_at' => now(), 'updated_at' => now()];
        DB::table($table)->insert($row);

        return $row['id'];
    }

    /** @return array<string, string> */
    private function documents(Branch $b, string $student): array
    {
        $enrollment = DB::table('enrollments')->where('branch_id', $b->id)->where('student_id', $student)->value('id');

        return array_filter([
            'enrollment' => $enrollment,
            'item' => DB::table('enrollment_items')->where('enrollment_id', $enrollment)->orderBy('sequence')->value('id'),
            'invoice' => DB::table('invoices')->where('branch_id', $b->id)->where('student_id', $student)->where('status', '!=', 'scheduled')->orderBy('id')->value('id'),
            'payment' => DB::table('payments')->where('branch_id', $b->id)->where('student_id', $student)->orderBy('id')->value('id'),
        ]);
    }

    /** @return array<string, string> route parameter => id */
    private function records(Branch $b): array
    {
        $by = ['created_by' => $this->owner->id];
        $student = DB::table('payments')->where('branch_id', $b->id)->orderByDesc('id')->value('student_id');
        $enrollment = DB::table('enrollments')->where('branch_id', $b->id)->where('student_id', $student)->value('id');
        $lead = $this->insert('leads', ['branch_id' => $b->id, 'name' => 'Lead '.$b->code, 'phone' => '+92300555'.random_int(1000, 9999), 'student_id' => $student, 'status' => 'admitted', 'admitted_at' => now()] + $by);
        $room = DB::table('rooms')->where('branch_id', $b->id)->value('id');
        foreach (['student_id' => $student, 'lead_id' => $lead] as $column => $id) {
            $appointment = $this->insert('appointments', ['branch_id' => $b->id, 'kind' => 'visit', 'contact_name' => 'Visitor', $column => $id, 'starts_at' => now()->addHour(), 'room_id' => $room] + $by);
        }
        $this->insert('fee_promises', ['branch_id' => $b->id, 'student_id' => $student, 'promised_date' => now()->toDateString(), 'status' => 'open'] + $by);
        $this->insert('student_reminder_settings', ['branch_id' => $b->id, 'student_id' => $student, 'muted' => true]);
        $this->insert('message_outbox', ['branch_id' => $b->id, 'channel' => 'sms', 'to_address' => '+923005550000', 'body' => 'Hello', 'status' => 'queued', 'related_type' => 'student', 'related_id' => $student, 'template_key' => 'fee_due_soon']);
        $link = $this->insert('online_links', ['branch_id' => $b->id, 'code' => 'link'.Str::lower($b->code), 'name' => 'Link '.$b->code, 'page' => 'register'] + $by);
        $registration = fn (array $x) => $this->insert('online_registrations', $x + ['branch_id' => $b->id, 'link_id' => $link, 'reference' => 'R-'.Str::upper(Str::random(8)), 'token_hash' => hash('sha256', Str::random()), 'name' => 'Web Visitor',
            'gender' => 'male', 'mobile' => '+923005551234', 'program_id' => DB::table('programs')->where('company_id', $this->company)->value('id'), 'lead_id' => $lead, 'idempotency_key' => (string) Str::uuid()]);
        $registration(['status' => 'approved', 'student_id' => $student, 'reviewed_by' => $this->owner->id, 'reviewed_at' => now()]);

        $issue = $this->as($b, fn () => app(SpecialCertificateIssuer::class)->issue(['type' => 'training', 'template' => 'classic_gold', 'language' => 'en', 'title' => 'Excel Workshop',
            'start' => '2026-03-01', 'end' => '2026-03-05', 'venue' => 'Main Lab', 'hours' => '20', 'student_id' => $student], $this->owner, $b->id));

        $path = "students/{$student}/doc.txt";
        Storage::disk('local')->put($path, 'x');

        return $this->documents($b, $student) + [
            'document' => $this->insert('student_documents', ['student_id' => $student, 'kind' => 'photo', 'disk' => 'local', 'path' => $path, 'mime' => 'text/plain', 'size_bytes' => 1]),
            'student' => $student, 'lead' => $lead, 'link' => $link, 'registration' => $registration([]),
            'issue' => $issue->id,
            'campaign' => $this->insert('campaigns', ['branch_id' => $b->id, 'name' => 'Campaign '.$b->code, 'body' => 'Hello'] + $by),
            'import' => $this->insert('marketing_imports', ['branch_id' => $b->id, 'user_id' => $this->owner->id, 'filename' => 'c.csv', 'path' => 'imports/none.csv', 'format' => 'csv', 'status' => 'done']),
            'saved' => $this->insert('saved_reports', ['branch_id' => $b->id, 'name' => 'Report '.$b->code, 'source' => 'invoices', 'shared' => true,
                'definition' => json_encode(['source' => 'invoices', 'columns' => ['student', 'number', 'balance'], 'filters' => []])] + $by),
            'revision' => $this->insert('fee_revisions', ['title' => 'New fees '.$b->code, 'effective_from' => now()->addMonth()->toDateString(), 'apply_to' => 'unissued'] + $by),
        ] + $this->payroll($b) + $this->offer($b) + $this->catalog($b);
    }

    /** @return array<string, string> */
    private function payroll(Branch $b): array
    {
        $staff = app(PayrollStaffService::class);
        $teacher = DB::table('enrollment_items as i')->join('enrollments as e', 'e.id', '=', 'i.enrollment_id')->where('e.branch_id', $b->id)->whereNotNull('i.teacher_id')
            ->whereNotIn('i.teacher_id', DB::table('payroll_profiles')->whereNotNull('user_id')->select('user_id'))->orderBy('i.teacher_id')->value('i.teacher_id'); // one profile per person
        $profile = $this->as($b, fn () => $staff->saveProfile(null, ['user_id' => $teacher, 'name' => 'Paid '.$b->code, 'joined_on' => now()->subYear()->toDateString(), 'is_active' => true], $b->id, $this->owner));
        $this->as($b, fn () => $staff->addRule($profile, ['kind' => 'base_salary', 'amount' => '20000', 'effective_from' => now()->subYear()->toDateString()], $this->owner));
        $run = $this->as($b, fn () => app(PayrollRunService::class)->create($b, now()->format('Y-m'), $this->owner));

        return ['profile' => $profile->id, 'run' => $run->id, 'line' => DB::table('payroll_run_lines')->where('run_id', $run->id)->value('id')];
    }

    /** @return array<string, string> */
    private function offer(Branch $b): array
    {
        return $this->as($b, function () use ($b) {
            $offer = app(OfferService::class)->create(['name' => 'Offer '.$b->code, 'type' => 'percent', 'value' => 10, 'fee_kinds' => ['tuition'], 'valid_from' => now()->toDateString(),
                'valid_to' => now()->addMonth()->toDateString(), 'one_per_student' => true, 'stackable' => false, 'design' => 'classic', 'accent' => '#0A66C2']);
            app(CouponService::class)->shared($offer, 'SAVE'.$b->code, 10, null);

            return ['offer' => $offer->id, 'coupon' => DB::table('coupons')->where('offer_id', $offer->id)->value('id')];
        });
    }

    /** @return array<string, string> */
    private function catalog(Branch $b): array
    {
        $first = fn (string $table, string $col = 'id') => DB::table($table)->where('company_id', $this->company)->orderBy('id')->value($col);

        return ['program' => $first('programs'), 'course' => $first('courses'), 'branch' => $b->id, 'role' => 'viewer',
            'user' => (string) DB::table('users')->where('default_branch_id', $b->id)->whereNull('deleted_at')->where('email', '!=', $this->owner->email)->orderBy('id')->value('uuid'),
            'voucher' => DB::table('accounting_journal_entries')->where('branch_id', DB::table('branches')->where('id', $b->id)->value('accounting_branch_id'))->whereNotNull('voucher_number')->value('voucher_number')];
    }
}
