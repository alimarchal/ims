<?php

namespace Database\Seeders;

use App\Models\Platform\Setting;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Pakistan / AJK public holidays 2026-2027 for every company (branch_id NULL = all branches), plus the weekly off day
 * (Sunday) setting when the company has none. Religious days follow the moon: the dates below are ESTIMATES (kind
 * religious) and must be corrected in Settings > Holidays once the official notification is out. When a religious estimate
 * falls on a fixed public holiday the two share one row (one row per date). Idempotent.
 */
class HolidaySeeder extends Seeder
{
    /** [date, name, name_ur] fixed-date gazetted holidays */
    public const PUBLIC = [
        ['02-05', 'Kashmir Solidarity Day', 'یوم یکجہتی کشمیر'],
        ['03-23', 'Pakistan Day', 'یوم پاکستان'],
        ['05-01', 'Labour Day', 'یوم مزدور'],
        ['05-28', 'Youm-e-Takbeer', 'یوم تکبیر'],
        ['08-14', 'Independence Day', 'یوم آزادی'],
        ['11-09', 'Iqbal Day', 'یوم اقبال'],
        ['12-25', 'Quaid-e-Azam Day', 'یوم قائد اعظم'],
    ];

    /** [date, name, name_ur] moon-sighting ESTIMATES (Umm al-Qura based; Pakistan may differ by a day) */
    public const RELIGIOUS = [
        // 2026 (1447-1448 AH)
        ['2026-03-17', 'Shab-e-Qadr (estimate)', 'شب قدر (متوقع)'],
        ['2026-03-20', 'Eid ul Fitr (estimate)', 'عید الفطر (متوقع)'],
        ['2026-03-21', 'Eid ul Fitr holiday (estimate)', 'عید الفطر تعطیل (متوقع)'],
        ['2026-03-22', 'Eid ul Fitr holiday (estimate)', 'عید الفطر تعطیل (متوقع)'],
        ['2026-05-27', 'Eid ul Adha (estimate)', 'عید الاضحیٰ (متوقع)'],
        ['2026-05-28', 'Eid ul Adha holiday (estimate)', 'عید الاضحیٰ تعطیل (متوقع)'],
        ['2026-05-29', 'Eid ul Adha holiday (estimate)', 'عید الاضحیٰ تعطیل (متوقع)'],
        ['2026-06-24', '9th Muharram (estimate)', '9 محرم (متوقع)'],
        ['2026-06-25', 'Ashura, 10th Muharram (estimate)', 'یوم عاشور (متوقع)'],
        ['2026-08-26', 'Eid Milad-un-Nabi (estimate)', 'عید میلاد النبی (متوقع)'],
        // 2027 (1448-1449 AH)
        ['2027-03-07', 'Shab-e-Qadr (estimate)', 'شب قدر (متوقع)'],
        ['2027-03-10', 'Eid ul Fitr (estimate)', 'عید الفطر (متوقع)'],
        ['2027-03-11', 'Eid ul Fitr holiday (estimate)', 'عید الفطر تعطیل (متوقع)'],
        ['2027-03-12', 'Eid ul Fitr holiday (estimate)', 'عید الفطر تعطیل (متوقع)'],
        ['2027-05-17', 'Eid ul Adha (estimate)', 'عید الاضحیٰ (متوقع)'],
        ['2027-05-18', 'Eid ul Adha holiday (estimate)', 'عید الاضحیٰ تعطیل (متوقع)'],
        ['2027-05-19', 'Eid ul Adha holiday (estimate)', 'عید الاضحیٰ تعطیل (متوقع)'],
        ['2027-06-14', '9th Muharram (estimate)', '9 محرم (متوقع)'],
        ['2027-06-15', 'Ashura, 10th Muharram (estimate)', 'یوم عاشور (متوقع)'],
        ['2027-08-15', 'Eid Milad-un-Nabi (estimate)', 'عید میلاد النبی (متوقع)'],
    ];

    public const YEARS = [2026, 2027];

    public function run(): void
    {
        foreach (DB::table('companies')->whereNull('deleted_at')->pluck('id') as $companyId) {
            self::seedFor($companyId);
        }
    }

    public static function seedFor(string $companyId): void
    {
        $days = [];
        foreach (self::YEARS as $year) {
            foreach (self::PUBLIC as [$md, $name, $ur]) {
                $days["{$year}-{$md}"] = ['name' => $name, 'name_ur' => $ur, 'kind' => 'public'];
            }
        }
        foreach (self::RELIGIOUS as [$date, $name, $ur]) {
            if (isset($days[$date])) {
                $days[$date]['name'] .= ' / '.$name;
                $days[$date]['name_ur'] .= ' / '.$ur;

                continue;
            }
            $days[$date] = ['name' => $name, 'name_ur' => $ur, 'kind' => 'religious'];
        }

        $now = now();
        $rows = [];
        foreach ($days as $date => $d) {
            $rows[] = ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => null, 'date' => $date,
                'name' => mb_substr($d['name'], 0, 120), 'name_ur' => mb_substr($d['name_ur'], 0, 120), 'kind' => $d['kind'],
                'is_closed' => true, 'created_at' => $now, 'updated_at' => $now];
        }
        DB::table('holidays')->insertOrIgnore($rows);

        $hasOffDays = DB::table('settings')->where('company_id', $companyId)->whereNull('branch_id')->where('key', 'calendar.weekly_off_days')->exists();
        if (! $hasOffDays) {
            Setting::put('calendar.weekly_off_days', [0], companyId: $companyId);
        }
    }
}
