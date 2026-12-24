<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Company lookups: districts (AJK + main districts of Pakistan), qualifications, phone networks, blood groups,
 * student statuses (stable codes) and generic lookups. Idempotent (ON CONFLICT DO NOTHING on the natural keys), safe to
 * run for every company on every deploy. Call LookupSeeder::seedFor($companyId) from company onboarding.
 */
class LookupSeeder extends Seeder
{
    public const DISTRICTS = [
        // AJK (all ten districts)
        ['Muzaffarabad', 'مظفرآباد', 'ajk'], ['Jhelum Valley (Hattian Bala)', 'جہلم ویلی', 'ajk'], ['Neelum', 'نیلم', 'ajk'],
        ['Bagh', 'باغ', 'ajk'], ['Haveli', 'حویلی', 'ajk'], ['Poonch (Rawalakot)', 'پونچھ', 'ajk'], ['Sudhnoti', 'سدھنوتی', 'ajk'],
        ['Kotli', 'کوٹلی', 'ajk'], ['Mirpur', 'میرپور', 'ajk'], ['Bhimber', 'بھمبر', 'ajk'],
        // Pakistan (main districts)
        ['Islamabad', 'اسلام آباد', 'ict'], ['Rawalpindi', 'راولپنڈی', 'punjab'], ['Murree', 'مری', 'punjab'], ['Attock', 'اٹک', 'punjab'],
        ['Jhelum', 'جہلم', 'punjab'], ['Lahore', 'لاہور', 'punjab'], ['Faisalabad', 'فیصل آباد', 'punjab'], ['Gujranwala', 'گوجرانوالہ', 'punjab'],
        ['Sialkot', 'سیالکوٹ', 'punjab'], ['Multan', 'ملتان', 'punjab'], ['Abbottabad', 'ایبٹ آباد', 'kp'], ['Mansehra', 'مانسہرہ', 'kp'],
        ['Peshawar', 'پشاور', 'kp'], ['Mardan', 'مردان', 'kp'], ['Swat', 'سوات', 'kp'], ['Karachi', 'کراچی', 'sindh'],
        ['Hyderabad', 'حیدرآباد', 'sindh'], ['Quetta', 'کوئٹہ', 'balochistan'], ['Gilgit', 'گلگت', 'gb'], ['Skardu', 'سکردو', 'gb'],
        ['Other', 'دیگر', 'other'],
    ];

    public const QUALIFICATIONS = [
        ['Primary', 'پرائمری'], ['Middle', 'مڈل'], ['Matric (SSC)', 'میٹرک'], ['Intermediate (HSSC)', 'انٹرمیڈیٹ'], ['DAE / Diploma', 'ڈپلومہ'],
        ['Bachelor (14 years)', 'بیچلر (14 سال)'], ['BS (16 years)', 'بی ایس (16 سال)'], ['Master', 'ماسٹر'], ['MPhil / PhD', 'ایم فل / پی ایچ ڈی'],
        ['Other', 'دیگر'],
    ];

    public const PHONE_NETWORKS = [['jazz', 'Jazz', 'جاز'], ['zong', 'Zong', 'زونگ'], ['telenor', 'Telenor', 'ٹیلی نار'], ['ufone', 'Ufone', 'یوفون'],
        ['scom', 'SCOM', 'ایس کام'], ['other', 'Other', 'دیگر']];

    public const BLOOD_GROUPS = ['A+', 'A-', 'B+', 'B-', 'AB+', 'AB-', 'O+', 'O-'];

    /** code => [label_en, label_ur, color] (App\Enums\StudentStatusCode) */
    public const STUDENT_STATUSES = [
        'applicant' => ['Applicant', 'درخواست گزار', 'blue'],
        'active' => ['Active', 'فعال', 'green'],
        'completed' => ['Completed', 'مکمل', 'teal'],
        'frozen' => ['Frozen', 'منجمد', 'amber'],
        'inactive' => ['Inactive', 'غیر فعال', 'amber'],
        'dropped' => ['Dropped', 'چھوڑ دیا', 'gray'],
        'transferred' => ['Transferred', 'منتقل', 'purple'],
        'expelled' => ['Expelled', 'خارج', 'red'],
    ];

    /** type => [code => [label_en, label_ur]] (App\Enums\LookupType) */
    public const LOOKUPS = [
        'admission_type' => [
            'general' => ['General', 'عام'], 'orphan' => ['Orphan', 'یتیم'], 'deserving' => ['Deserving', 'مستحق'],
            'widow' => ['Widow', 'بیوہ'], 'disabled' => ['Person with disability', 'معذور'],
        ],
        'computer_knowledge' => [
            'none' => ['None', 'کوئی نہیں'], 'beginner' => ['Beginner', 'ابتدائی'], 'satisfactory' => ['Satisfactory', 'تسلی بخش'], 'expert' => ['Expert', 'ماہر'],
        ],
        'referral_source' => [
            'walk_in' => ['Walk-in', 'خود آئے'], 'facebook' => ['Facebook', 'فیس بک'], 'whatsapp' => ['WhatsApp', 'واٹس ایپ'],
            'friend' => ['Friend / family', 'دوست / خاندان'], 'alumni' => ['Former student', 'سابق طالب علم'], 'banner' => ['Banner / flyer', 'بینر / اشتہار'],
            'other' => ['Other', 'دیگر'],
        ],
        'certification_required' => [
            'institute' => ['Institute certificate', 'ادارے کا سرٹیفکیٹ'], 'ajk_tevta' => ['AJK-TEVTA', 'اے جے کے ٹیوٹا'],
            'navttc' => ['NAVTTC', 'نیوٹیک'], 'none' => ['Not required', 'ضرورت نہیں'],
        ],
        'concession_reason' => [
            'merit' => ['Merit', 'میرٹ'], 'sibling' => ['Sibling studying', 'بہن / بھائی زیر تعلیم'], 'orphan' => ['Orphan', 'یتیم'],
            'deserving' => ['Financial need', 'مالی ضرورت'], 'staff_family' => ['Staff family', 'عملے کا خاندان'], 'promotion' => ['Promotion / coupon', 'پروموشن'],
            'other' => ['Other', 'دیگر'],
        ],
        'document_type' => [
            'photo' => ['Student photo', 'طالب علم کی تصویر'], 'cnic_front' => ['CNIC front', 'شناختی کارڈ (سامنے)'],
            'cnic_back' => ['CNIC back', 'شناختی کارڈ (پیچھے)'], 'other' => ['Other document', 'دیگر دستاویز'],
        ],
    ];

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

        DB::table('districts')->insertOrIgnore(array_map(
            fn ($d, $i) => $row(['name' => $d[0], 'name_ur' => $d[1], 'region' => $d[2], 'sort' => $i + 1]),
            self::DISTRICTS, array_keys(self::DISTRICTS),
        ));

        DB::table('qualifications')->insertOrIgnore(array_map(
            fn ($q, $i) => $row(['name' => $q[0], 'name_ur' => $q[1], 'sort' => $i + 1]),
            self::QUALIFICATIONS, array_keys(self::QUALIFICATIONS),
        ));

        DB::table('phone_networks')->insertOrIgnore(array_map(
            fn ($n, $i) => $row(['code' => $n[0], 'name' => $n[1], 'name_ur' => $n[2], 'sort' => $i + 1]),
            self::PHONE_NETWORKS, array_keys(self::PHONE_NETWORKS),
        ));

        DB::table('blood_groups')->insertOrIgnore(array_map(
            fn ($b, $i) => $row(['code' => $b, 'sort' => $i + 1]),
            self::BLOOD_GROUPS, array_keys(self::BLOOD_GROUPS),
        ));

        $sort = 0;
        $statuses = [];
        foreach (self::STUDENT_STATUSES as $code => [$en, $ur, $color]) {
            $statuses[] = $row(['code' => $code, 'label_en' => $en, 'label_ur' => $ur, 'color' => $color, 'is_system' => true, 'sort' => ++$sort]);
        }
        DB::table('student_statuses')->insertOrIgnore($statuses);

        $lookups = [];
        foreach (self::LOOKUPS as $type => $codes) {
            $sort = 0;
            foreach ($codes as $code => [$en, $ur]) {
                $lookups[] = $row(['type' => $type, 'code' => $code, 'label_en' => $en, 'label_ur' => $ur, 'sort' => ++$sort,
                    'is_system' => $type === 'document_type']); // the program uses these four itself
            }
        }
        DB::table('lookups')->insertOrIgnore($lookups);
    }
}
