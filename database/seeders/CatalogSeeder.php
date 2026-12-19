<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * DEMO catalogue of a computer-training institute (15 courses, 8 programs, fee heads with effective-dated rates, discount
 * schemes, a late-fee rule, pace plans, assessment components, rooms and hourly 09:00-19:00 slots for every branch).
 * Figures are SAMPLE DATA modelled on public information about Muzaffarabad IT institutes (docs/design/moon_creations.md):
 * replace them with the institute's own catalogue. Idempotent: rows are matched on their natural keys; rates and
 * discount schemes are only seeded for a company that has none yet.
 */
class CatalogSeeder extends Seeder
{
    public const DEMO_NOTE = 'DEMO sample rate - replace with your own';

    /** code => [name, name_ur, credit_hours] */
    public const COURSES = [
        'WORD' => ['MS Word', 'ایم ایس ورڈ', 26],
        'EXCEL' => ['MS Excel', 'ایم ایس ایکسل', 26],
        'PPT' => ['MS PowerPoint', 'ایم ایس پاورپوائنٹ', 26],
        'INPAGE' => ['InPage Urdu', 'ان پیج اردو', 26],
        'PS' => ['Adobe Photoshop', 'ایڈوبی فوٹوشاپ', 26],
        'AI' => ['Adobe Illustrator', 'ایڈوبی السٹریٹر', 26],
        'CDR' => ['CorelDRAW', 'کورل ڈرا', 26],
        'ACCESS' => ['MS Access', 'ایم ایس ایکسیس', 26],
        'EXCEL-ADV' => ['Advanced Excel', 'ایڈوانس ایکسل', 26],
        'WEB' => ['Web Design (HTML, CSS, JavaScript)', 'ویب ڈیزائن', 26],
        'SMM' => ['Digital Marketing & Social Media', 'ڈیجیٹل مارکیٹنگ', 26],
        'FREELANCE' => ['Freelancing Essentials', 'فری لانسنگ', 26],
        'CANVA' => ['Canva Design', 'کینوا ڈیزائن', 26],
        'ANDROID' => ['Android App Development', 'اینڈرائیڈ ایپ ڈویلپمنٹ', 78],
        'ENG' => ['Spoken English', 'انگریزی بول چال', 78],
    ];

    /** code => [name, name_ur, kind, months, [course codes in order]] */
    public const PROGRAMS = [
        'CIT' => ['Certificate in Information Technology', 'سرٹیفکیٹ ان آئی ٹی', 'certificate', 3, ['WORD', 'EXCEL', 'PPT']],
        'DIT' => ['Diploma in Information Technology', 'ڈپلومہ ان آئی ٹی', 'diploma', 6, ['WORD', 'EXCEL', 'PPT', 'INPAGE', 'PS', 'AI']],
        'DITY' => ['One-Year Diploma in Information Technology', 'ایک سالہ ڈپلومہ ان آئی ٹی', 'diploma', 12,
            ['WORD', 'EXCEL', 'PPT', 'INPAGE', 'PS', 'AI', 'CDR', 'ACCESS', 'EXCEL-ADV', 'WEB', 'SMM', 'FREELANCE']],
        'GD' => ['Graphic Designing', 'گرافک ڈیزائننگ', 'short_course', 3, ['PS', 'AI', 'CDR']],
        'WEBF' => ['Web Design & Freelancing', 'ویب ڈیزائن اور فری لانسنگ', 'short_course', 3, ['WEB', 'SMM', 'FREELANCE']],
        'ANDROID' => ['Android App Development', 'اینڈرائیڈ ایپ ڈویلپمنٹ', 'short_course', 3, ['ANDROID']],
        'ENGLISH' => ['Spoken English Language Course', 'انگریزی بول چال کورس', 'special', 3, ['ENG']],
        'CANVA' => ['Canva Design (1 month)', 'کینوا ڈیزائن', 'short_course', 1, ['CANVA']],
    ];

    /** code => [name, name_ur, hours_per_day] */
    public const PACE_PLANS = [
        'regular' => ['Regular (1 hour/day)', 'ریگولر', 1],
        'fast_track' => ['Fast Track (2 hours/day)', 'فاسٹ ٹریک', 2],
        'crash' => ['Crash (4 hours/day)', 'کریش', 4],
    ];

    /** code => [name, name_ur, kind, income_account_role] */
    public const FEE_TYPES = [
        'registration' => ['Registration / admission fee', 'داخلہ فیس', 'registration', 'income.admission'],
        'tuition' => ['Tuition fee (per course)', 'ٹیوشن فیس', 'tuition', 'income.tuition'],
        'diploma' => ['Diploma / certificate charges', 'ڈپلومہ فیس', 'diploma', 'income.diploma'],
        'board_tevta' => ['AJK-TEVTA board charges', 'ٹیوٹا بورڈ فیس', 'diploma', 'income.diploma'],
        'exam' => ['Examination fee', 'امتحانی فیس', 'exam', 'income.exam'],
        'material' => ['Course material', 'کورس میٹریل', 'material', 'income.material'],
        'late_fine' => ['Late payment fine', 'لیٹ فیس جرمانہ', 'fine', 'income.fine'],
    ];

    public const COMPONENTS = [
        'theory' => ['Theory', 'تھیوری', 40], 'practical' => ['Practical', 'پریکٹیکل', 40], 'viva' => ['Viva', 'زبانی امتحان', 10],
        'assignment' => ['Assignment', 'اسائنمنٹ', 5], 'attendance' => ['Attendance', 'حاضری', 5],
    ];

    /** The future-dated tuition increase every demo rate history shows. */
    public const INCREASE_FROM = '2027-02-01';

    public function run(): void
    {
        foreach (DB::table('companies')->whereNull('deleted_at')->pluck('id') as $companyId) {
            self::seedFor($companyId);
        }
    }

    public static function seedFor(string $companyId): void
    {
        $now = now();
        $row = fn (array $data) => ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'created_at' => $now, 'updated_at' => $now] + $data;

        DB::table('courses')->insertOrIgnore(collect(self::COURSES)->map(fn ($c, $code) => $row(
            ['code' => $code, 'name' => $c[0], 'name_ur' => $c[1], 'credit_hours' => $c[2]]))->values()->all());
        DB::table('programs')->insertOrIgnore(collect(self::PROGRAMS)->map(fn ($p, $code) => $row(
            ['code' => $code, 'name' => $p[0], 'name_ur' => $p[1], 'kind' => $p[2], 'duration_months' => $p[3]]))->values()->all());
        $sort = 0;
        DB::table('pace_plans')->insertOrIgnore(collect(self::PACE_PLANS)->map(function ($p, $code) use ($row, &$sort) {
            return $row(['code' => $code, 'name' => $p[0], 'name_ur' => $p[1], 'hours_per_day' => $p[2], 'sort' => ++$sort]);
        })->values()->all());
        $sort = 0;
        DB::table('fee_types')->insertOrIgnore(collect(self::FEE_TYPES)->map(function ($f, $code) use ($row, &$sort) {
            return $row(['code' => $code, 'name' => $f[0], 'name_ur' => $f[1], 'kind' => $f[2], 'income_account_role' => $f[3], 'sort' => ++$sort]);
        })->values()->all());
        $sort = 0;
        DB::table('assessment_components')->insertOrIgnore(collect(self::COMPONENTS)->map(function ($c, $code) use ($row, &$sort) {
            return $row(['code' => $code, 'name' => $c[0], 'name_ur' => $c[1], 'max_marks' => $c[2], 'sort' => ++$sort]);
        })->values()->all());

        $course = DB::table('courses')->where('company_id', $companyId)->pluck('id', 'code');
        $program = DB::table('programs')->where('company_id', $companyId)->pluck('id', 'code');
        $pace = DB::table('pace_plans')->where('company_id', $companyId)->pluck('id', 'code');
        $feeType = DB::table('fee_types')->where('company_id', $companyId)->pluck('id', 'code');

        // (program, sequence) is a DEFERRABLE key, which ON CONFLICT cannot use: only fill programs that have no courses yet
        $linked = DB::table('program_courses')->where('company_id', $companyId)->distinct()->pluck('program_id')->flip();
        $links = [];
        foreach (self::PROGRAMS as $code => $p) {
            if ($linked->has($program[$code])) {
                continue;
            }
            foreach ($p[4] as $i => $courseCode) {
                $links[] = $row(['program_id' => $program[$code], 'course_id' => $course[$courseCode], 'sequence' => $i + 1]);
            }
        }
        DB::table('program_courses')->insert($links);

        self::seedRoomsAndSlots($companyId);

        if (! DB::table('fee_rates')->where('company_id', $companyId)->exists()) {
            $rate = fn (string $type, string $amount, string $from, ?string $to = null, array $keys = []) => $row($keys + [
                'fee_type_id' => $feeType[$type], 'course_id' => null, 'program_id' => null, 'pace_plan_id' => null, 'branch_id' => null,
                'amount' => $amount, 'effective_from' => $from, 'effective_to' => $to, 'reason' => self::DEMO_NOTE,
            ]);
            $beforeIncrease = date('Y-m-d', strtotime(self::INCREASE_FROM.' -1 day'));

            $rates = [
                // registration went up on 1 July 2026 (history)
                $rate('registration', '1500.00', '2025-07-01', '2026-06-30'),
                $rate('registration', '2000.00', '2026-07-01'),
                // standard tuition per course, future-dated increase
                $rate('tuition', '3000.00', '2025-07-01', $beforeIncrease),
                $rate('tuition', '3500.00', self::INCREASE_FROM),
                // crash pace premium (pace-specific beats global)
                $rate('tuition', '3500.00', '2025-07-01', $beforeIncrease, ['pace_plan_id' => $pace['crash']]),
                $rate('tuition', '4000.00', self::INCREASE_FROM, null, ['pace_plan_id' => $pace['crash']]),
                $rate('exam', '500.00', '2025-07-01'),
                $rate('board_tevta', '5000.00', '2025-07-01'),
            ];
            // course-specific tuition (beats every global / pace rate)
            foreach (['PS' => '3500.00', 'AI' => '3500.00', 'CDR' => '3500.00', 'ANDROID' => '8000.00', 'ENG' => '7500.00',
                'CANVA' => '2500.00', 'FREELANCE' => '2500.00'] as $code => $amount) {
                $rates[] = $rate('tuition', $amount, '2025-07-01', null, ['course_id' => $course[$code]]);
            }
            // diploma / certificate charges per program
            foreach (['CIT' => '1500.00', 'DIT' => '2500.00', 'DITY' => '4000.00', 'GD' => '1000.00'] as $code => $amount) {
                $rates[] = $rate('diploma', $amount, '2025-07-01', null, ['program_id' => $program[$code]]);
            }
            DB::table('fee_rates')->insert($rates);

            DB::table('late_fee_rules')->insert($row([
                'branch_id' => null, 'fee_type_id' => $feeType['late_fine'], 'grace_days' => 5, 'type' => 'percent', 'value' => '10.00',
                'cap' => '500.00', 'effective_from' => '2025-07-01', 'effective_to' => null,
            ]));
        }

        if (! DB::table('discount_schemes')->where('company_id', $companyId)->exists()) {
            $schemes = [
                // code => [name, type, value, kinds, requires_approval, coupon, valid_from, valid_to, max]
                'sibling' => ['Sibling concession 10%', 'percent', '10.00', ['tuition'], false, null, null, null, null],
                'merit' => ['Merit scholarship 20%', 'percent', '20.00', ['tuition'], true, null, null, null, null],
                'orphan' => ['Orphan / deserving 50%', 'percent', '50.00', ['tuition', 'registration'], true, null, null, null, null],
                'flat_500' => ['Flat Rs 500 per course', 'flat', '500.00', ['tuition'], false, null, null, null, null],
                'welcome_2027' => ['New year coupon: free registration', 'percent', '100.00', ['registration'], false, 'WELCOME2027', '2026-12-01', '2027-03-31', 200],
            ];
            foreach ($schemes as $code => [$name, $type, $value, $kinds, $approval, $coupon, $from, $to, $max]) {
                $scheme = $row(['code' => $code, 'name' => $name, 'type' => $type, 'value' => $value, 'requires_approval' => $approval,
                    'coupon_code' => $coupon, 'valid_from' => $from, 'valid_to' => $to, 'max_redemptions' => $max]);
                DB::table('discount_schemes')->insert($scheme);
                DB::table('discount_scheme_fee_kinds')->insert(array_map(
                    fn ($kind) => $row(['discount_scheme_id' => $scheme['id'], 'fee_kind' => $kind]), $kinds));
            }
        }
    }

    /** Lab 1 (20 seats), Lab 2 (16), Room 1 (25) and hourly slots 09:00-19:00 for every branch of the company. */
    public static function seedRoomsAndSlots(string $companyId): void
    {
        $now = now();
        foreach (DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->pluck('id') as $branchId) {
            $base = fn (array $data) => ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId,
                'created_at' => $now, 'updated_at' => $now] + $data;

            DB::table('rooms')->insertOrIgnore([
                $base(['name' => 'Lab 1', 'kind' => 'lab', 'capacity' => 20]),
                $base(['name' => 'Lab 2', 'kind' => 'lab', 'capacity' => 16]),
                $base(['name' => 'Room 1', 'kind' => 'classroom', 'capacity' => 25]),
            ]);

            if (! DB::table('time_slots')->where('company_id', $companyId)->where('branch_id', $branchId)->exists()) {
                $slots = [];
                for ($h = 9; $h < 19; $h++) {
                    $slots[] = $base(['label' => sprintf('%02d:00 - %02d:00', $h, $h + 1), 'starts_at' => sprintf('%02d:00', $h),
                        'ends_at' => sprintf('%02d:00', $h + 1), 'sort' => $h - 8]);
                }
                DB::table('time_slots')->insert($slots);
            }
        }
    }
}
