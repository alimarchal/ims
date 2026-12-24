<?php

namespace Database\Seeders;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Branch;
use App\Models\Company;
use App\Models\User;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Enrollment\ScheduleIntent;
use App\Services\Fees\FeeRateResolver;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Spatie\Permission\Models\Role;

/**
 * DEMO data for dashboards and screenshots: a demo institute with 2 branches, ~300 students with realistic Pakistani names,
 * guardians, phones (E.164) and e-mails, enrolments with scheduled course runs (working days, rooms, hourly slots),
 * discounts, invoices (registration, one per course run, diploma), receipts with allocations, late fines, a few refunds,
 * marks; spread over the 12 months before today. Deterministic (fixed random seed) and IDEMPOTENT: a company that already
 * has students is left alone. No accounting code is called: the accounting module posts these documents later (backfill).
 *
 * Target company: $companyId when set by the caller, else slug `demo-institute` (created with an owner
 * owner@demo.test / password when missing).
 */
class DemoSeeder extends Seeder
{
    public const COMPANY_SLUG = 'demo-institute';

    public const STUDENTS = 300;

    public ?string $companyId = null;

    /** Number of students to create (tests use a small number). */
    public int $students = self::STUDENTS;

    private const MALE = ['Muhammad Ali', 'Ahmed', 'Hamza', 'Usman', 'Bilal', 'Zeeshan', 'Faisal', 'Imran', 'Kamran', 'Saad', 'Hassan', 'Hussain',
        'Abdullah', 'Danish', 'Waqas', 'Adeel', 'Asad', 'Junaid', 'Shoaib', 'Arslan', 'Raheel', 'Tariq', 'Sohail', 'Fahad', 'Owais', 'Zain',
        'Talha', 'Haris', 'Shahzad', 'Naveed', 'Umair', 'Sajid', 'Mudassar', 'Aqib', 'Ibrahim', 'Waleed', 'Noman', 'Rizwan', 'Shahid', 'Khurram'];

    private const FEMALE = ['Ayesha', 'Fatima', 'Zainab', 'Maryam', 'Hira', 'Sana', 'Iqra', 'Mahnoor', 'Rabia', 'Amna', 'Sidra', 'Kiran', 'Saba',
        'Nimra', 'Anum', 'Bushra', 'Saima', 'Mehwish', 'Areeba', 'Laiba', 'Aiman', 'Noor', 'Eman', 'Hafsa', 'Kinza', 'Sadia', 'Rimsha', 'Tayyaba'];

    private const FAMILY = ['Awan', 'Abbasi', 'Qureshi', 'Mughal', 'Raja', 'Chaudhry', 'Butt', 'Khan', 'Mir', 'Shah', 'Kazmi', 'Gillani', 'Bukhari',
        'Sheikh', 'Malik', 'Rathore', 'Sudhan', 'Khawaja', 'Lone', 'Dar', 'Hashmi', 'Tanoli', 'Swati', 'Jarral', 'Minhas', 'Naqvi', 'Abbasi'];

    private const AREAS = ['Chattar', 'Upper Chattar', 'Tariqabad', 'Plate', 'Lower Plate', 'Garhi Dupatta', 'Domel', 'Madina Market', 'Gojra',
        'Ambore', 'Chehla Bandi', 'Shaheed Gali', 'Jalalabad', 'Naluchi', 'Bela Noor Shah', 'Sathra', 'Kohala Road'];

    /** network code => mobile prefixes */
    private const NETWORKS = ['jazz' => ['300', '301', '302', '303', '304', '305', '306', '320', '321', '322', '323'],
        'zong' => ['310', '311', '312', '313', '314', '315', '316', '317'], 'telenor' => ['340', '341', '342', '343', '344', '345', '346', '347'],
        'ufone' => ['330', '331', '332', '333', '334', '335', '336'], 'scom' => ['355']];

    private CarbonImmutable $today;

    private array $usedPhones = [];

    private array $usedCnics = [];

    public function run(): void
    {
        mt_srand(20261219);
        $tenant = app(CurrentTenant::class);
        $this->today = CarbonImmutable::now('Asia/Karachi')->startOfDay();

        [$companyId, $branches, $staff] = $tenant->withoutTenancy(fn () => $this->ensureCompany());

        LookupSeeder::seedFor($companyId);
        HolidaySeeder::seedFor($companyId);
        CatalogSeeder::seedFor($companyId);
        TechnicalCatalogSeeder::seedFor($companyId); // demo default ON: real technical / vocational course names, sample PKR fees
        $this->seedBranchOverride($companyId, $branches[1]);

        if (DB::table('students')->where('company_id', $companyId)->exists()) {
            $this->command?->info('DemoSeeder: company already has students, demo people/billing skipped.');

            return;
        }

        DB::transaction(fn () => $tenant->runAs($companyId, null, fn () => $this->seedPeopleAndMoney($companyId, $branches, $staff)));
        $this->command?->info('DemoSeeder: demo institute seeded ('.$this->students.' students).');
    }

    /** @return array{0: string, 1: list<Branch>, 2: array{reception: array<string,int>, teachers: list<int>}} */
    private function ensureCompany(): array
    {
        $company = $this->companyId !== null
            ? Company::query()->findOrFail($this->companyId)
            : Company::query()->where('slug', self::COMPANY_SLUG)->first();

        if ($company === null) {
            $created = app(CreateCompanyWithDefaults::class)([
                'name' => 'DEMO Institute of Information Technology',
                'short_name' => 'DEMO',
                'slug' => self::COMPANY_SLUG,
                'city' => 'Muzaffarabad',
                'phone' => '+92-5822-000000',
                'branch_name' => 'Main Campus (DEMO)',
                'branch_code' => 'MAIN',
                'owner_name' => 'Demo Owner',
                'owner_email' => 'owner@demo.test',
                'owner_password' => 'password',
            ]);
            $company = $created['company'];
        }

        $branches = Branch::withoutGlobalScopes()->where('company_id', $company->id)->where('is_active', true)->orderByDesc('is_main')->orderBy('code')->get();
        if ($branches->count() < 2) {
            $second = new Branch;
            $second->forceFill(['company_id' => $company->id, 'code' => 'GD', 'name' => 'Garhi Dupatta Campus (DEMO)', 'city' => 'Muzaffarabad',
                'is_main' => false, 'is_active' => true])->save();
            $branches->push($second);
        }
        $branches = $branches->take(2)->values()->all();

        $staff = ['reception' => [], 'teachers' => []];
        foreach ($branches as $branch) {
            $staff['reception'][$branch->id] = $this->ensureUser($company->id, $branch, 'reception.'.strtolower($branch->code).'@demo.test',
                'Receptionist '.$branch->code, 'staff', 'receptionist');
        }
        foreach (['Sir Kashif Abbasi', 'Miss Nadia Qureshi', 'Sir Waseem Mughal', 'Miss Farah Kazmi'] as $i => $name) {
            $staff['teachers'][] = $this->ensureUser($company->id, $branches[$i % 2], 'teacher'.($i + 1).'@demo.test', $name, 'teacher', 'teacher');
        }

        return [$company->id, $branches, $staff];
    }

    private function ensureUser(string $companyId, Branch $branch, string $email, string $name, string $type, string $role): int
    {
        $user = User::withTrashed()->where('email', $email)->first();
        if ($user === null) {
            $user = new User;
            $user->forceFill(['name' => $name, 'email' => $email, 'password' => Hash::make('password'), 'company_id' => $companyId,
                'default_branch_id' => $branch->id, 'is_active' => true, 'account_type' => $type, 'locale' => 'en',
                'email_verified_at' => now(), 'password_changed_at' => now()])->save();
            $user->grantBranches([$branch->id]);
            if (Role::query()->where('name', $role)->exists()) {
                $user->assignRole($role);
            }
        }

        return (int) $user->id;
    }

    /** Branch override: the second (suburban) campus charges less tuition than the company-wide rate. */
    private function seedBranchOverride(string $companyId, Branch $branch): void
    {
        $tuition = DB::table('fee_types')->where('company_id', $companyId)->where('code', 'tuition')->value('id');
        $exists = DB::table('fee_rates')->where('company_id', $companyId)->where('branch_id', $branch->id)->exists();
        if ($tuition !== null && ! $exists) {
            DB::table('fee_rates')->insert(['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'fee_type_id' => $tuition,
                'branch_id' => $branch->id, 'amount' => '2500.00', 'effective_from' => '2025-07-01',
                'reason' => CatalogSeeder::DEMO_NOTE.' (branch override)', 'created_at' => now(), 'updated_at' => now()]);
        }
    }

    // ------------------------------------------------------------------ people and money

    private function seedPeopleAndMoney(string $companyId, array $branches, array $staff): void
    {
        $now = now();
        $ids = fn (string $table, string $key = 'code') => DB::table($table)->where('company_id', $companyId)->pluck('id', $key)->all();
        $status = $ids('student_statuses');
        $district = DB::table('districts')->where('company_id', $companyId)->pluck('id', 'name')->all();
        $qualification = array_values($ids('qualifications', 'name'));
        $bloodGroup = array_values($ids('blood_groups'));
        $network = $ids('phone_networks');
        $lookup = DB::table('lookups')->where('company_id', $companyId)->get(['id', 'type', 'code'])->groupBy('type')
            ->map(fn ($rows) => $rows->pluck('id', 'code')->all())->all();
        $programs = DB::table('programs')->where('company_id', $companyId)->get()->keyBy('code');
        $courses = DB::table('courses')->where('company_id', $companyId)->get()->keyBy('id');
        $programCourses = DB::table('program_courses')->where('company_id', $companyId)->orderBy('sequence')->get()->groupBy('program_id');
        $paces = DB::table('pace_plans')->where('company_id', $companyId)->get()->keyBy('code');
        $feeTypes = DB::table('fee_types')->where('company_id', $companyId)->get()->keyBy('code');
        $schemes = DB::table('discount_schemes')->where('company_id', $companyId)->get()->keyBy('code');
        $schemeKinds = DB::table('discount_scheme_fee_kinds')->where('company_id', $companyId)->get()->groupBy('discount_scheme_id')
            ->map(fn ($rows) => $rows->pluck('fee_kind')->all())->all();
        $components = $ids('assessment_components');
        $rooms = DB::table('rooms')->where('company_id', $companyId)->get()->groupBy('branch_id');
        $slots = DB::table('time_slots')->where('company_id', $companyId)->orderBy('starts_at')->get()->groupBy('branch_id');
        $calendars = [];
        foreach ($branches as $b) {
            $calendars[$b->id] = WorkingCalendar::for($companyId, $b->id);
        }
        $resolver = app(FeeRateResolver::class);
        $numbers = app(NumberSequenceService::class);

        $rows = ['students' => [], 'guardians' => [], 'student_guardians' => [], 'contact_points' => [], 'student_status_history' => [],
            'enrollments' => [], 'enrollment_items' => [], 'enrollment_discounts' => [], 'enrollment_marks' => []];
        $invoices = [];   // id => [row, lines[], pay plan]
        $start = $this->today->subYear()->addDay();
        $span = $start->diffInDays($this->today);
        $base = fn (array $data) => $data + ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'created_at' => $now, 'updated_at' => $now];

        // admissions sorted by date so admission numbers follow time
        $admissions = [];
        for ($i = 0; $i < $this->students; $i++) {
            $branch = $branches[mt_rand(1, 100) <= 60 ? 0 : 1];
            // more admissions in recent months and around Jan / Jul intakes
            $offset = (int) round($span * (1 - (mt_rand(0, 1000) / 1000) ** 1.4));
            $admissions[] = [$branch, $calendars[$branch->id]->firstWorkingDayFrom($start->addDays(min($offset, (int) $span)))];
        }
        usort($admissions, fn ($a, $b) => $a[1] <=> $b[1]);

        $previousGuardian = null;
        foreach ($admissions as $n => [$branch, $admitted]) {
            if ($admitted->greaterThan($this->today)) {
                $admitted = $calendars[$branch->id]->previousWorkingDay($this->today->addDay());
            }
            $cal = $calendars[$branch->id];
            $female = mt_rand(1, 100) <= 45;
            $family = self::pick(self::FAMILY);
            $studentId = (string) Str::uuid7();
            $districtName = self::weighted(['Muzaffarabad' => 70, 'Jhelum Valley (Hattian Bala)' => 8, 'Neelum' => 6, 'Bagh' => 5,
                'Poonch (Rawalakot)' => 3, 'Mansehra' => 3, 'Abbottabad' => 2, 'Rawalpindi' => 2, 'Islamabad' => 1]);
            $age = mt_rand(1, 100) <= 80 ? mt_rand(15, 24) : mt_rand(25, 40);

            $rows['students'][] = [
                'id' => $studentId, 'company_id' => $companyId, 'branch_id' => $branch->id,
                'admission_no' => $numbers->next('admission', $branch, $admitted),
                'first_name' => self::pick($female ? self::FEMALE : self::MALE), 'last_name' => $family, 'gender' => $female ? 'female' : 'male',
                'dob' => $admitted->subYears($age)->subDays(mt_rand(0, 360))->toDateString(),
                'cnic' => mt_rand(1, 100) <= 80 ? $this->cnic($female) : null,
                'qualification_id' => self::pick($qualification), 'district_id' => $district[$districtName] ?? null,
                'address' => 'House '.mt_rand(1, 400).', '.self::pick(self::AREAS).', '.explode(' (', $districtName)[0],
                'blood_group_id' => mt_rand(1, 100) <= 70 ? self::pick($bloodGroup) : null,
                'status_id' => $status['active'], 'admitted_on' => $admitted->toDateString(),
                'referral_source_id' => $lookup['referral_source'][self::weighted(['walk_in' => 30, 'facebook' => 25, 'whatsapp' => 15, 'friend' => 20,
                    'alumni' => 5, 'banner' => 5])] ?? null,
                'admission_type_id' => $lookup['admission_type'][self::weighted(['general' => 85, 'deserving' => 8, 'orphan' => 4, 'widow' => 3])] ?? null,
                'computer_knowledge_id' => $lookup['computer_knowledge'][self::weighted(['none' => 25, 'beginner' => 50, 'satisfactory' => 20, 'expert' => 5])] ?? null,
                'created_by' => $staff['reception'][$branch->id], 'created_at' => $admitted->setTime(10, 0), 'updated_at' => $admitted->setTime(10, 0),
            ];
            $sIdx = array_key_last($rows['students']);

            // guardian: siblings share the previous guardian sometimes
            if ($previousGuardian !== null && mt_rand(1, 100) <= 8) {
                $guardianId = $previousGuardian['id'];
                $rows['students'][$sIdx]['last_name'] = $previousGuardian['family'];
            } else {
                $guardianId = (string) Str::uuid7();
                $married = $female && $age >= 24 && mt_rand(1, 100) <= 50;
                $rows['guardians'][] = $base(['id' => $guardianId, 'name' => self::pick(self::MALE).' '.$family, 'cnic' => mt_rand(1, 100) <= 60 ? $this->cnic(false) : null,
                    'occupation' => self::pick(['Government employee', 'Shopkeeper', 'Teacher', 'Farmer', 'Driver', 'Business', 'Overseas', 'Retired', null])]);
                $previousGuardian = ['id' => $guardianId, 'family' => $family, 'relationship' => $married ? 'husband' : 'father'];
                $rows['contact_points'][] = $this->phone($base, $network, ['guardian_id' => $guardianId, 'is_primary' => true, 'label' => 'Mobile']);
            }
            $rows['student_guardians'][] = $base(['student_id' => $studentId, 'guardian_id' => $guardianId,
                'relationship' => $previousGuardian['relationship'], 'is_primary' => true, 'is_emergency' => true]);

            $rows['contact_points'][] = $this->phone($base, $network, ['student_id' => $studentId, 'is_primary' => true, 'label' => 'Mobile']);
            if (mt_rand(1, 100) <= 20) {
                $rows['contact_points'][] = $this->phone($base, $network, ['student_id' => $studentId, 'is_primary' => false, 'label' => 'Second SIM', 'whatsapp_opt_in' => false]);
            }
            if (mt_rand(1, 100) <= 45) {
                $rows['contact_points'][] = $base(['student_id' => $studentId, 'kind' => 'email', 'is_primary' => true, 'email_opt_in' => true, 'label' => 'E-mail',
                    'value' => strtolower(Str::slug($rows['students'][$sIdx]['first_name'].'.'.$family, '.')).mt_rand(1, 999).'@'.self::pick(['gmail.com', 'yahoo.com', 'outlook.com'])]);
            }

            // ~3% only applied: no enrolment yet
            if ($n % 33 === 7 && $admitted->greaterThan($this->today->subDays(20))) {
                $rows['students'][$sIdx]['status_id'] = $status['applicant'];
                $rows['student_status_history'][] = $this->history($companyId, $studentId, $status['applicant'], $admitted, 'Admission form received', $staff['reception'][$branch->id]);

                continue;
            }

            // ------------------------------------------------ enrolment and schedule
            $programCode = self::weighted(['CIT' => 25, 'DIT' => 30, 'DITY' => 12, 'GD' => 10, 'WEBF' => 8, 'ANDROID' => 4, 'ENGLISH' => 7, 'CANVA' => 4]);
            $program = $programs[$programCode];
            $pace = $paces[self::weighted(['regular' => 60, 'fast_track' => 25, 'crash' => 15])];
            $hours = (float) $pace->hours_per_day;
            $slotCount = (int) max(1, round($hours));
            $joining = $cal->addWorkingDays($admitted, mt_rand(1, 5));
            $teacher = self::pick($staff['teachers']);
            $enrollmentId = (string) Str::uuid7();
            $branchSlots = $slots[$branch->id]->values();
            $room = self::pick($rooms[$branch->id]->all());
            $slotIndex = mt_rand(0, $branchSlots->count() - $slotCount);

            $cursor = $joining;
            $items = [];
            foreach ($programCourses[$program->id] as $pc) {
                $course = $courses[$pc->course_id];
                $first = $cal->firstWorkingDayFrom($cursor);
                $end = $cal->runEnd($first, (int) ceil($course->credit_hours / $hours));
                $items[] = ['id' => (string) Str::uuid7(), 'course' => $course, 'sequence' => $pc->sequence, 'starts' => $first, 'ends' => $end];
                $cursor = $end->addDay();
            }
            $lastEnd = end($items)['ends'];

            $roll = mt_rand(1, 100);
            $dropOn = null;
            if ($roll <= 8 && $joining->lessThan($this->today)) {
                $enrollmentStatus = 'dropped';
                $dropOn = $joining->addDays(mt_rand(5, max(6, (int) $joining->diffInDays(min($lastEnd, $this->today)))));
                $dropOn = $dropOn->greaterThan($this->today) ? $this->today : $dropOn;
            } elseif ($roll <= 12 && $joining->lessThan($this->today) && $lastEnd->greaterThan($this->today)) {
                $enrollmentStatus = 'frozen';
            } else {
                $enrollmentStatus = $lastEnd->lessThan($this->today) ? 'completed' : 'active';
            }

            $rows['enrollments'][] = $base(['id' => $enrollmentId, 'branch_id' => $branch->id, 'student_id' => $studentId, 'program_id' => $program->id,
                'pace_plan_id' => $pace->id, 'enrolled_on' => $admitted->toDateString(), 'joining_date' => $joining->toDateString(),
                'status' => $enrollmentStatus, 'teacher_id' => $teacher, 'price_locked_as_of' => mt_rand(1, 100) <= 10 ? $admitted->toDateString() : null,
                'created_by' => $staff['reception'][$branch->id]]);

            foreach ($items as $it) {
                $itemStatus = match (true) {
                    $dropOn !== null && $it['starts']->greaterThan($dropOn) => 'skipped',
                    $dropOn !== null && $it['ends']->greaterThanOrEqualTo($dropOn) => 'skipped',
                    $it['ends']->lessThan($this->today) => 'done',
                    $it['starts']->lessThanOrEqualTo($this->today) => 'running',
                    default => 'planned',
                };
                $rows['enrollment_items'][] = $base(['id' => $it['id'], 'enrollment_id' => $enrollmentId, 'course_id' => $it['course']->id,
                    'sequence' => $it['sequence'], 'room_id' => $room->id, 'slot_id' => $branchSlots[$slotIndex]->id, 'slot_count' => $slotCount,
                    'slot_ids' => json_encode($branchSlots->slice($slotIndex, $slotCount)->pluck('id')->values()->all()),
                    'teacher_id' => $teacher, 'starts_on' => $it['starts']->toDateString(), 'ends_on' => $it['ends']->toDateString(), 'status' => $itemStatus]);
                if ($itemStatus === 'done') {
                    foreach (['theory' => 40, 'practical' => 40, 'viva' => 10] as $code => $max) {
                        $rows['enrollment_marks'][] = $base(['enrollment_item_id' => $it['id'], 'component_id' => $components[$code],
                            'obtained' => round($max * mt_rand(55, 98) / 100, 2), 'max_marks' => $max, 'entered_by' => $teacher]);
                    }
                }
            }

            // student status + history
            $current = match ($enrollmentStatus) {
                'completed' => 'completed', 'dropped' => 'dropped', 'frozen' => 'frozen', default => 'active'
            };
            $rows['students'][$sIdx]['status_id'] = $status[$current];
            $rows['student_status_history'][] = $this->history($companyId, $studentId, $status['active'], $admitted, 'Admitted', $staff['reception'][$branch->id]);
            if ($current !== 'active') {
                $when = match ($current) {
                    'completed' => $lastEnd->addDay(), 'dropped' => $dropOn, default => $this->today->subDays(mt_rand(1, 20))
                };
                $rows['student_status_history'][] = $this->history($companyId, $studentId, $status[$current], $when,
                    ['completed' => 'Program completed', 'dropped' => 'Left the course', 'frozen' => 'Paused on request'][$current], $staff['reception'][$branch->id]);
            }

            // discount
            $discount = null;
            if (mt_rand(1, 100) <= 25) {
                $code = $admitted->greaterThanOrEqualTo(CarbonImmutable::parse('2026-12-01')) && mt_rand(1, 100) <= 40
                    ? 'welcome_2027' : self::weighted(['sibling' => 40, 'merit' => 25, 'orphan' => 10, 'flat_500' => 25]);
                $scheme = $schemes[$code];
                $discount = ['id' => (string) Str::uuid7(), 'scheme' => $scheme, 'kinds' => $schemeKinds[$scheme->id] ?? []];
                $rows['enrollment_discounts'][] = $base(['id' => $discount['id'], 'enrollment_id' => $enrollmentId, 'discount_scheme_id' => $scheme->id,
                    'type' => $scheme->type, 'value' => $scheme->value,
                    'concession_reason_id' => $lookup['concession_reason'][['sibling' => 'sibling', 'merit' => 'merit', 'orphan' => 'orphan', 'flat_500' => 'promotion', 'welcome_2027' => 'promotion'][$code]] ?? null,
                    'requested_by' => $staff['reception'][$branch->id], 'approved_by' => $staff['reception'][$branch->id], 'approved_at' => $admitted->setTime(11, 0)]);
            }

            // ------------------------------------------------ invoices (fee events)
            $payer = self::weighted(['good' => 68, 'late' => 15, 'defaulter' => 10, 'prepay' => 7]);
            $events = [['registration', null, $admitted, $admitted->addDays(5), 'Registration fee - '.$program->name]];
            foreach ($items as $it) {
                $issue = $it['starts']->subDays(3)->max($admitted);
                $events[] = ['tuition', $it, $issue, $it['starts']->addDays(4)->max($issue), 'Tuition - '.$it['course']->name];
            }
            $events[] = ['diploma', null, $lastEnd, $lastEnd->addDays(7), 'Diploma / certificate charges - '.$program->name];

            $studentInvoices = [];
            foreach ($events as [$typeCode, $it, $issue, $due, $description]) {
                $rate = $resolver->resolve($feeTypes[$typeCode]->id, $it['course']->id ?? null, $program->id, $pace->id, $branch->id, $issue);
                if ($rate === null) {
                    continue;
                }
                $gross = (string) $rate->amount;
                $discountAmount = '0.00';
                if ($discount !== null && ($discount['kinds'] === [] || in_array($feeTypes[$typeCode]->kind, $discount['kinds'], true))) {
                    $discountAmount = $discount['scheme']->type === 'percent'
                        ? number_format(round((float) $gross * (float) $discount['scheme']->value / 100, 2), 2, '.', '')
                        : number_format(min((float) $gross, (float) $discount['scheme']->value), 2, '.', '');
                }
                $voided = $dropOn !== null && $issue->greaterThan($dropOn);
                $invoiceId = (string) Str::uuid7();
                $studentInvoices[] = $invoiceId;
                $invoices[$invoiceId] = [
                    'row' => ['id' => $invoiceId, 'company_id' => $companyId, 'branch_id' => $branch->id, 'number' => null, 'student_id' => $studentId,
                        'enrollment_id' => $enrollmentId, 'issue_date' => $issue->toDateString(), 'due_date' => $due->toDateString(),
                        'status' => $issue->lessThanOrEqualTo($this->today) ? 'issued' : 'scheduled', 'created_by' => $staff['reception'][$branch->id],
                        'created_at' => $admitted->setTime(10, 30), 'updated_at' => $admitted->setTime(10, 30)],
                    'lines' => [$base(['invoice_id' => $invoiceId, 'fee_type_id' => $feeTypes[$typeCode]->id, 'enrollment_item_id' => $it['id'] ?? null,
                        'enrollment_discount_id' => $discountAmount !== '0.00' ? $discount['id'] : null, 'fee_rate_id' => $rate->id,
                        'description' => Str::limit($description, 155), 'qty' => 1, 'unit_amount' => $gross, 'discount_amount' => $discountAmount])],
                    'net' => (float) $gross - (float) $discountAmount, 'branch' => $branch, 'payer' => $payer, 'void' => $voided,
                    'issue' => $issue, 'due' => $due, 'student' => $studentId, 'fine' => 0.0,
                ];
            }

            // prepayers pay the whole schedule (incl. scheduled invoices) at admission in one receipt, sometimes with an advance on top
            if ($payer === 'prepay') {
                $invoices[$studentInvoices[0]]['prepay_all'] = array_values(array_filter($studentInvoices, fn ($id) => ! $invoices[$id]['void']));
            }
        }

        // ------------------------------------------------ write people (bulk inserts need identical keys per row)
        $contactDefaults = ['student_id' => null, 'guardian_id' => null, 'user_id' => null, 'phone_network_id' => null, 'label' => null,
            'is_primary' => false, 'sms_opt_in' => false, 'whatsapp_opt_in' => false, 'email_opt_in' => false, 'is_active' => true];
        $rows['contact_points'] = array_map(fn ($r) => $r + $contactDefaults, $rows['contact_points']);
        foreach ($rows as $table => $data) {
            if ($table === 'enrollment_marks') {
                continue;
            }
            foreach (array_chunk($data, 500) as $chunk) {
                DB::table($table)->insert($chunk);
            }
        }
        foreach (array_chunk($rows['enrollment_marks'], 500) as $chunk) {
            DB::table('enrollment_marks')->insert($chunk);
        }

        // ------------------------------------------------ invoices in issue order (numbers follow issue dates)
        uasort($invoices, fn ($a, $b) => [$a['issue'], $a['row']['id']] <=> [$b['issue'], $b['row']['id']]);
        $lateFine = $feeTypes['late_fine'];
        $payments = [];
        foreach ($invoices as $id => &$inv) {
            if ($inv['row']['status'] === 'issued' && ! $inv['void']) {
                $inv['row']['number'] = $numbers->next('invoice', $inv['branch'], $inv['issue']);
            }
            if ($inv['void']) {
                $inv['row']['status'] = 'scheduled';
            }
            DB::table('invoices')->insert($inv['row']);
            DB::table('invoice_lines')->insert($inv['lines']);

            if ($inv['void']) {
                DB::table('invoices')->where('id', $id)->update(['status' => 'void', 'voided_at' => $now, 'void_reason' => 'Student left the program',
                    'voided_by' => $inv['row']['created_by']]);

                continue;
            }

            // decide when / how much this invoice gets paid
            if (isset($inv['prepay_all'])) {
                $payments[] = ['date' => $inv['issue'], 'inv' => $inv, 'alloc' => $inv['prepay_all'], 'partial' => false, 'extra' => mt_rand(1, 3) === 1 ? 1000 : 0];

                continue;
            }
            if ($inv['payer'] === 'prepay' || $inv['row']['status'] !== 'issued') {
                continue; // covered by the prepayment, or not issued yet
            }
            $paidOn = match ($inv['payer']) {
                'good' => $inv['issue']->addDays(mt_rand(0, 6)),
                'late' => $inv['due']->addDays(mt_rand(3, 25)),
                default => mt_rand(1, 100) <= 45 ? $inv['due']->addDays(mt_rand(10, 60)) : null,
            };
            $overdueDays = $inv['due']->diffInDays($paidOn?->min($this->today) ?? $this->today, false); // paid later than today: late until today only
            if ($overdueDays > 5 && $inv['net'] > 0) {
                $fine = min(round($inv['net'] * 0.10), 500.0);
                DB::table('invoice_lines')->insert($base(['invoice_id' => $id, 'fee_type_id' => $lateFine->id, 'description' => 'Late payment fine',
                    'qty' => 1, 'unit_amount' => number_format($fine, 2, '.', ''), 'discount_amount' => '0.00', 'sort' => 9]));
                $inv['fine'] = $fine;
            }
            if ($paidOn !== null && $paidOn->lessThanOrEqualTo($this->today) && $inv['net'] > 0) {
                $payments[] = ['date' => $paidOn, 'inv' => $inv, 'alloc' => [$id], 'partial' => $inv['payer'] === 'defaulter' && mt_rand(1, 2) === 1, 'extra' => 0];
            }
        }
        unset($inv);

        // ------------------------------------------------ receipts in date order (numbers follow dates)
        usort($payments, fn ($a, $b) => $a['date'] <=> $b['date']);
        $refundables = [];
        foreach ($payments as $p) {
            $inv = $p['inv'];
            $branch = $inv['branch'];
            $due = [];
            foreach ($p['alloc'] as $invoiceId) {
                $due[$invoiceId] = DB::table('invoices')->where('company_id', $companyId)->where('id', $invoiceId)->value('balance');
            }
            $due = array_filter(array_map('floatval', $due), fn ($v) => $v > 0);
            if ($due === []) {
                continue;
            }
            $amount = array_sum($due);
            if ($p['partial']) {
                $amount = max(500.0, floor($amount * 0.5 / 100) * 100);
            }
            $method = self::weighted(['cash' => 70, 'jazzcash' => 10, 'easypaisa' => 8, 'bank' => 7, 'cheque' => 3, 'card' => 2]);
            $paymentId = (string) Str::uuid7();
            DB::table('payments')->insert(['id' => $paymentId, 'company_id' => $companyId, 'branch_id' => $branch->id,
                'number' => $numbers->next('receipt', $branch, $p['date']), 'student_id' => $inv['student'], 'received_on' => $p['date']->toDateString(),
                'method' => $method, 'amount' => number_format($amount + $p['extra'], 2, '.', ''),
                'reference' => $method === 'cash' ? null : strtoupper(Str::random(3)).mt_rand(100000, 999999),
                'received_by' => $staff['reception'][$branch->id], 'status' => 'posted',
                'created_at' => $p['date']->setTime(12, 0), 'updated_at' => $p['date']->setTime(12, 0)]);
            $left = $amount;
            foreach ($due as $invoiceId => $balance) {
                $part = min($balance, $left);
                if ($part <= 0) {
                    break;
                }
                DB::table('payment_allocations')->insert($base(['payment_id' => $paymentId, 'invoice_id' => $invoiceId, 'amount' => number_format($part, 2, '.', '')]));
                $left -= $part;
            }
            if ($p['extra'] > 0) {
                $refundables[] = [$paymentId, $branch, $p['date']];
            }
        }

        // ------------------------------------------------ refunds of some advances
        foreach (array_slice($refundables, 0, 3) as [$paymentId, $branch, $date]) {
            $on = $date->addDays(mt_rand(10, 30))->min($this->today);
            DB::table('refunds')->insert($base(['branch_id' => $branch->id, 'number' => $numbers->next('refund', $branch, $on), 'payment_id' => $paymentId,
                'method' => 'cash', 'amount' => '1000.00', 'refunded_on' => $on->toDateString(), 'reason' => 'Advance returned on request',
                'status' => 'posted', 'created_by' => $staff['reception'][$branch->id]]));
        }

        ScheduleIntent::fill($companyId); // so a holiday moves the demo schedules like real ones
    }

    // ------------------------------------------------------------------ helpers

    private function history(string $companyId, string $studentId, string $statusId, CarbonImmutable $when, string $reason, int $by): array
    {
        return ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'student_id' => $studentId, 'status_id' => $statusId,
            'changed_at' => $when->setTime(10, 0), 'reason' => $reason, 'changed_by' => $by];
    }

    private function phone(callable $base, array $network, array $owner): array
    {
        $net = self::weighted(['jazz' => 40, 'zong' => 22, 'telenor' => 15, 'ufone' => 13, 'scom' => 10]);
        do {
            $value = '+92'.self::pick(self::NETWORKS[$net]).str_pad((string) mt_rand(0, 9999999), 7, '0', STR_PAD_LEFT);
        } while (isset($this->usedPhones[$value]));
        $this->usedPhones[$value] = true;

        return $base(['kind' => 'mobile', 'value' => $value, 'phone_network_id' => $network[$net] ?? null, 'sms_opt_in' => true,
            'whatsapp_opt_in' => mt_rand(1, 100) <= 85] + $owner);
    }

    /** AJK-style CNIC (82xxx), last digit odd for men, even for women. */
    private function cnic(bool $female): string
    {
        do {
            $last = mt_rand(0, 4) * 2 + ($female ? 0 : 1);
            $value = '82'.str_pad((string) mt_rand(100, 999), 3, '0').str_pad((string) mt_rand(0, 9999999), 7, '0', STR_PAD_LEFT).$last;
        } while (isset($this->usedCnics[$value]));
        $this->usedCnics[$value] = true;

        return $value;
    }

    private static function pick(array $values): mixed
    {
        return $values[array_rand($values)];
    }

    /** @param array<string, int> $weights */
    private static function weighted(array $weights): string
    {
        $roll = mt_rand(1, array_sum($weights));
        foreach ($weights as $key => $weight) {
            if (($roll -= $weight) <= 0) {
                return (string) $key;
            }
        }

        return (string) array_key_last($weights);
    }
}
