<?php

namespace Database\Seeders;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * DEMO technical / vocational catalogue for a Pakistani computer-and-skills institute: individual software and skill courses
 * (current product names, see docs/design/technical_courses_sources.md for what was verified), programmes that bundle them
 * (CIT / DIT / DITY, Office Automation, diplomas, NAVTTC-style short programmes with an NVQF level note) and SAMPLE fee rates in PKR.
 *
 * Idempotent: rows are matched on their natural keys (company + code) and never overwritten, except that the legacy CatalogSeeder
 * courses get their category / software label once. Fee rates are only added for a course or programme that has no rate of that fee
 * type yet. Every row it creates carries is_demo = true so the owner can find, edit (also through Excel import) or deactivate them.
 * All amounts are DEMO amounts: replace them with the institute's own fees.
 */
class TechnicalCatalogSeeder extends Seeder
{
    public const DEMO_NOTE = 'DEMO sample rate (PKR) - replace with your own';

    public const RATE_FROM = '2026-07-01';

    /**
     * code => [name, name_ur, credit_hours, category, [duration_value, duration_unit]|null, hours_per_day|null, room_kind,
     *          software/version label, nvqf level|null, sample tuition per course|null]
     * Credit hours are contact hours of one run; the course length follows the pace plan unless a fixed length is given.
     */
    public const COURSES = [
        // computer basics and office
        'BASICS' => ['Computer Basics & Internet', 'کمپیوٹر بنیادی معلومات اور انٹرنیٹ', 30, 'computer', null, null, 'computer_lab', 'Windows 11, Internet, e-mail', null, 2500],
        'TYPING' => ['English Typing & Keyboard Skills', 'انگریزی ٹائپنگ', 30, 'office', null, null, 'computer_lab', 'Typing tutor, MS Word', null, 2000],
        'URDUTYPE' => ['Urdu Typing (InPage & Unicode)', 'اردو ٹائپنگ', 26, 'office', null, null, 'computer_lab', 'InPage Urdu (Professional), Unicode Urdu keyboards', null, 2000],
        'WORD' => ['Microsoft Word', 'ایم ایس ورڈ', 26, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024', null, null],
        'EXCEL' => ['Microsoft Excel', 'ایم ایس ایکسل', 26, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024', null, null],
        'PPT' => ['Microsoft PowerPoint', 'ایم ایس پاورپوائنٹ', 26, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024', null, null],
        'OUTLOOK' => ['Microsoft Outlook & E-mail', 'آؤٹ لک اور ای میل', 12, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024 (Outlook)', null, 1500],
        'ACCESS' => ['Microsoft Access', 'ایم ایس ایکسیس', 26, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024 (Access)', null, null],
        'TEAMS' => ['Microsoft 365 & Teams', 'مائیکروسافٹ 365 اور ٹیمز', 12, 'office', null, null, 'computer_lab', 'Microsoft 365 (Teams, OneDrive, SharePoint basics)', null, 1500],
        'EXCEL-ADV' => ['Advanced Excel', 'ایڈوانس ایکسل', 26, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024', null, 3500],
        'EXCEL-VBA' => ['Excel Macros & VBA', 'ایکسل میکروز اور وی بی اے', 30, 'office', null, null, 'computer_lab', 'Microsoft 365 / Office 2024', null, 4500],
        'PBI' => ['Power BI', 'پاور بی آئی', 40, 'office', null, null, 'computer_lab', 'Power BI Desktop (monthly release)', null, 6000],
        'GWS' => ['Google Workspace', 'گوگل ورک اسپیس', 20, 'office', null, null, 'computer_lab', 'Google Workspace (Docs, Sheets, Slides, Drive, Meet)', null, 2500],
        'INPAGE' => ['InPage Urdu', 'ان پیج اردو', 26, 'office', null, null, 'computer_lab', 'InPage Urdu (Professional)', null, null],
        'ACCT' => ['Bookkeeping & Computerized Accounting', 'بک کیپنگ اور کمپیوٹرائزڈ اکاؤنٹنگ', 40, 'office', null, null, 'computer_lab', 'Double entry, vouchers, trial balance', null, 4000],
        'QB' => ['QuickBooks', 'کوئیک بکس', 40, 'office', null, null, 'computer_lab', 'QuickBooks Online / Desktop (current)', null, 5000],
        'TALLY' => ['Tally Prime', 'ٹیلی پرائم', 40, 'office', null, null, 'computer_lab', 'Tally Prime (current release)', null, 5000],
        // design and media
        'PS' => ['Adobe Photoshop', 'ایڈوبی فوٹوشاپ', 26, 'design', null, null, 'computer_lab', 'Photoshop 2027 (v28)', null, null],
        'AI' => ['Adobe Illustrator', 'ایڈوبی السٹریٹر', 26, 'design', null, null, 'computer_lab', 'Adobe Creative Cloud (current release)', null, null],
        'INDESIGN' => ['Adobe InDesign', 'ایڈوبی ان ڈیزائن', 26, 'design', null, null, 'computer_lab', 'Adobe Creative Cloud (current release)', null, 3500],
        'PREMIERE' => ['Adobe Premiere Pro', 'ایڈوبی پریمیئر پرو', 40, 'design', null, null, 'computer_lab', 'Premiere Pro 2027', null, 5000],
        'AFTEREFX' => ['Adobe After Effects', 'ایڈوبی آفٹر ایفیکٹس', 40, 'design', null, null, 'computer_lab', 'Adobe Creative Cloud (current release)', null, 5000],
        'VIDEDIT' => ['Video Editing (Premiere Pro & CapCut)', 'ویڈیو ایڈیٹنگ', 40, 'design', null, null, 'computer_lab', 'Premiere Pro 2027, CapCut', null, 5000],
        'CDR' => ['CorelDRAW', 'کورل ڈرا', 26, 'design', null, null, 'computer_lab', 'CorelDRAW Graphics Suite 2026', null, null],
        'CANVA' => ['Canva Design', 'کینوا ڈیزائن', 26, 'design', [1, 'months'], null, 'computer_lab', 'Canva (Pro / Teams)', null, null],
        'UIUX' => ['UI/UX Design with Figma', 'یو آئی / یو ایکس ڈیزائن', 40, 'design', null, null, 'computer_lab', 'Figma (current)', null, 5000],
        'ACAD' => ['AutoCAD 2D & 3D', 'آٹو کیڈ', 60, 'design', null, null, 'computer_lab', 'AutoCAD 2027', null, 8000],
        'SKETCHUP' => ['SketchUp', 'اسکیچ اپ', 30, 'design', null, null, 'computer_lab', 'SketchUp 2027', null, 4500],
        // programming and web
        'PY' => ['Python Programming', 'پائتھون پروگرامنگ', 60, 'programming', null, null, 'computer_lab', 'Python 3.15', null, 6000],
        'HTML' => ['HTML & CSS', 'ایچ ٹی ایم ایل اور سی ایس ایس', 26, 'programming', null, null, 'computer_lab', 'HTML5, CSS3', null, 3000],
        'JS' => ['JavaScript', 'جاوا اسکرپٹ', 40, 'programming', null, null, 'computer_lab', 'Modern JavaScript (ES2024+)', null, 4500],
        'REACT' => ['React.js', 'ری ایکٹ', 40, 'programming', null, null, 'computer_lab', 'React 19', null, 6000],
        'PHP' => ['PHP Programming', 'پی ایچ پی', 40, 'programming', null, null, 'computer_lab', 'PHP 8.x', null, 5000],
        'LARAVEL' => ['PHP Laravel Framework', 'لاراویل', 40, 'programming', null, null, 'computer_lab', 'Laravel 13', null, 6000],
        'WP' => ['WordPress Website Design', 'ورڈپریس ویب سائٹ', 30, 'programming', null, null, 'computer_lab', 'WordPress (current release)', null, 4500],
        'SQL' => ['SQL & Databases', 'ایس کیو ایل اور ڈیٹا بیس', 30, 'programming', null, null, 'computer_lab', 'PostgreSQL / MySQL', null, 4000],
        'GIT' => ['Git & GitHub', 'گٹ اور گٹ ہب', 12, 'programming', null, null, 'computer_lab', 'Git, GitHub', null, 1500],
        'WEB' => ['Web Design (HTML, CSS, JavaScript)', 'ویب ڈیزائن', 26, 'programming', null, null, 'computer_lab', 'HTML5, CSS3, JavaScript', null, null],
        'ANDROID' => ['Android App Development', 'اینڈرائیڈ ایپ ڈویلپمنٹ', 78, 'programming', null, null, 'computer_lab', 'Android Studio, Kotlin / Flutter', null, null],
        'AITOOLS' => ['ChatGPT & AI Tools (Prompt Engineering)', 'چیٹ جی پی ٹی اور اے آئی ٹولز', 20, 'computer', [1, 'months'], null, 'computer_lab', 'ChatGPT, Gemini, Claude, Copilot (tools change quickly)', null, 3000],
        'MLBASIC' => ['AI & Machine Learning Basics', 'اے آئی اور مشین لرننگ بنیادی', 60, 'programming', null, null, 'computer_lab', 'Python 3.15, scikit-learn', null, 9000],
        'CYBER' => ['Cyber Security Fundamentals', 'سائبر سیکیورٹی', 60, 'computer', null, null, 'computer_lab', 'Kali Linux, Wireshark', null, 8000],
        'CCNA' => ['Computer Networking (CCNA)', 'کمپیوٹر نیٹ ورکنگ', 78, 'computer', null, null, 'computer_lab', 'Cisco CCNA, Packet Tracer', null, 9000],
        // marketing and freelancing
        'SMM' => ['Digital Marketing & Social Media', 'ڈیجیٹل مارکیٹنگ', 26, 'computer', null, null, 'computer_lab', 'Meta Business Suite, Google Ads', null, null],
        'SEO' => ['Search Engine Optimization (SEO)', 'ایس ای او', 26, 'computer', null, null, 'computer_lab', 'Google Search Console, Analytics', null, 4000],
        'FREELANCE' => ['Freelancing Essentials', 'فری لانسنگ', 26, 'computer', null, null, 'computer_lab', 'Fiverr, Upwork, payment gateways', null, null],
        'ECOM' => ['E-Commerce Management', 'ای کامرس مینجمنٹ', 30, 'computer', null, null, 'computer_lab', 'Daraz seller centre, marketplaces', null, 4500],
        'SHOPIFY' => ['Shopify & Dropshipping', 'شاپیفائی اور ڈراپ شپنگ', 30, 'computer', null, null, 'computer_lab', 'Shopify (current)', null, 5000],
        'AMZVA' => ['Amazon Virtual Assistant & FBA', 'ایمازون وی اے اور ایف بی اے', 40, 'computer', null, null, 'computer_lab', 'Amazon Seller Central, product research tools', null, 8000],
        // vocational
        'HWREP' => ['Computer Hardware & Troubleshooting', 'کمپیوٹر ہارڈویئر اور ٹربل شوٹنگ', 40, 'vocational', null, null, 'workshop', 'PC assembly, Windows installation', null, 5000],
        'MOBREP' => ['Mobile Phone Repairing', 'موبائل ریپیئرنگ', 60, 'vocational', null, null, 'workshop', 'Hardware & software repair, soldering station', null, 8000],
        'CCTV' => ['CCTV & Security Systems', 'سی سی ٹی وی اور سیکیورٹی سسٹم', 30, 'vocational', null, null, 'workshop', 'IP / analog cameras, DVR / NVR', null, 5000],
        'ELEC' => ['Electrical Wiring (Domestic)', 'الیکٹریشن ڈومیسٹک', 120, 'vocational', null, null, 'workshop', 'Wiring, DB boards, safety', null, 12000],
        'SOLAR' => ['Solar PV Installation', 'سولر پینل انسٹالیشن', 80, 'vocational', null, null, 'workshop', 'Grid-tie / hybrid inverters, sizing', null, 10000],
        // language, exam preparation, religious studies
        'ENG-15D' => ['Spoken English (15 days)', 'انگریزی بول چال (15 دن)', 15, 'language', [15, 'days'], 1.0, 'english_room', 'Daily conversation', null, 2500],
        'ENG-1M' => ['Spoken English (1 month)', 'انگریزی بول چال (1 ماہ)', 26, 'language', [1, 'months'], 1.0, 'english_room', 'Daily conversation, basic grammar', null, 4500],
        'ENG' => ['Spoken English (3 months)', 'انگریزی بول چال (3 ماہ)', 78, 'language', [3, 'months'], 1.0, 'english_room', 'Grammar, speaking, writing', null, 7500],
        'IELTS' => ['IELTS Preparation', 'آئیلٹس کی تیاری', 60, 'exam_prep', [2, 'months'], 1.5, 'english_room', 'IELTS Academic / General (Cambridge books, mock tests)', null, 15000],
        'ARABIC' => ['Arabic Language (Basic)', 'عربی زبان (بنیادی)', 40, 'language', [2, 'months'], 1.0, 'classroom', 'Arabic reading, speaking basics', null, 4000],
        'QURAN' => ['Quran Reading (Nazra) with Tajweed', 'قرآن ناظرہ مع تجوید', 40, 'language', [2, 'months'], 1.0, 'classroom', 'Noorani Qaida, Nazra', null, 3000],
    ];

    /**
     * code => [name, name_ur, kind, months, category, billing_mode, nvqf level|null, note, [course codes in order],
     *          sample programme tuition (single billing)|null, sample certificate charge|null]
     */
    public const PROGRAMS = [
        'CIT' => ['Certificate in Information Technology', 'سرٹیفکیٹ ان آئی ٹی', 'certificate', 3, 'computer', 'per_course', null, null, ['WORD', 'EXCEL', 'PPT'], null, 1500],
        'DIT' => ['Diploma in Information Technology', 'ڈپلومہ ان آئی ٹی', 'diploma', 6, 'computer', 'per_course', null, null, ['WORD', 'EXCEL', 'PPT', 'INPAGE', 'PS', 'AI'], null, 2500],
        'DITY' => ['One-Year Diploma in Information Technology', 'ایک سالہ ڈپلومہ ان آئی ٹی', 'diploma', 12, 'computer', 'per_course', null, null,
            ['BASICS', 'WORD', 'EXCEL', 'PPT', 'INPAGE', 'PS', 'AI', 'CDR', 'ACCESS', 'EXCEL-ADV', 'WEB', 'SMM', 'FREELANCE'], null, 4000],
        'OA' => ['Office Automation', 'آفس آٹومیشن', 'certificate', 3, 'office', 'per_course', null, 'Closest NAVTTC listing: Computer Application & Office Professional (3 months).',
            ['BASICS', 'TYPING', 'WORD', 'EXCEL', 'PPT', 'OUTLOOK'], null, 1500],
        'GD' => ['Graphic Designing', 'گرافک ڈیزائننگ', 'short_course', 3, 'design', 'per_course', null, null, ['PS', 'AI', 'CDR'], null, 1000],
        'GDD' => ['Diploma in Graphic Design', 'ڈپلومہ ان گرافک ڈیزائن', 'diploma', 6, 'design', 'per_course', null, null, ['PS', 'AI', 'INDESIGN', 'CDR', 'CANVA', 'PREMIERE'], null, 2500],
        'VIDEO' => ['Video Editing & Motion Graphics', 'ویڈیو ایڈیٹنگ اور موشن گرافکس', 'short_course', 3, 'design', 'per_course', null, null, ['VIDEDIT', 'PREMIERE', 'AFTEREFX'], null, 1000],
        'WDD' => ['Diploma in Web Development', 'ڈپلومہ ان ویب ڈیولپمنٹ', 'diploma', 6, 'programming', 'per_course', null, null, ['HTML', 'JS', 'SQL', 'PHP', 'LARAVEL', 'WP', 'GIT'], null, 2500],
        'WEBF' => ['Web Design & Freelancing', 'ویب ڈیزائن اور فری لانسنگ', 'short_course', 3, 'programming', 'per_course', null, null, ['WEB', 'SMM', 'FREELANCE'], null, null],
        'PYAI' => ['Python & AI Fundamentals', 'پائتھون اور اے آئی', 'certificate', 3, 'programming', 'per_course', null, null, ['PY', 'AITOOLS', 'MLBASIC'], null, 1500],
        'ANDROID' => ['Android App Development', 'اینڈرائیڈ ایپ ڈویلپمنٹ', 'short_course', 3, 'programming', 'per_course', null, null, ['ANDROID'], null, null],
        'DM' => ['Digital Marketing', 'ڈیجیٹل مارکیٹنگ', 'certificate', 3, 'computer', 'per_course', null, null, ['SMM', 'SEO', 'CANVA', 'AITOOLS'], null, 1500],
        'FREEL' => ['Freelancing & Virtual Assistant', 'فری لانسنگ اور ورچوئل اسسٹنٹ', 'certificate', 3, 'computer', 'per_course', null, 'Topics follow the DigiSkills-style freelancing, e-commerce and VA courses.',
            ['FREELANCE', 'AMZVA', 'SHOPIFY', 'AITOOLS'], null, 1500],
        'ACC' => ['Accounting (QuickBooks & Tally)', 'اکاؤنٹنگ (کوئیک بکس اور ٹیلی)', 'diploma', 6, 'office', 'per_course', null, null, ['ACCT', 'EXCEL', 'QB', 'TALLY'], null, 2500],
        'NETSEC' => ['Networking & Cyber Security', 'نیٹ ورکنگ اور سائبر سیکیورٹی', 'diploma', 6, 'computer', 'per_course', null, null, ['HWREP', 'CCNA', 'CYBER'], null, 2500],
        'CADP' => ['AutoCAD & 3D Drafting', 'آٹو کیڈ اور تھری ڈی ڈرافٹنگ', 'certificate', 3, 'design', 'per_course', null, 'NAVTTC lists Advance CAD CAM as a 3-month short course (code 070715CD).', ['ACAD', 'SKETCHUP'], null, 1500],
        'MOBILE' => ['Mobile Phone Repairing', 'موبائل ریپیئرنگ', 'short_course', 3, 'vocational', 'per_course', null, null, ['MOBREP'], null, null],
        'CCTVP' => ['CCTV & Security Technician', 'سی سی ٹی وی ٹیکنیشن', 'short_course', 3, 'vocational', 'per_course', null, null, ['CCTV', 'CCNA'], null, null],
        'ELECP' => ['Electrician (Domestic) & Solar', 'الیکٹریشن اور سولر', 'certificate', 6, 'vocational', 'per_course', null, 'Trade course; confirm the level with the awarding body before advertising.', ['ELEC', 'SOLAR'], null, 2000],
        // NAVTTC-style programmes: names and durations follow public NAVTTC listings (see the sources document); fees are DEMO self-paid
        // amounts: government-funded NAVTTC / TEVTA seats are free of charge.
        'NV-CAOP' => ['Computer Application & Office Professional (NAVTTC style)', 'کمپیوٹر ایپلیکیشن اور آفس پروفیشنل', 'certificate', 3, 'office', 'per_course', null,
            'NAVTTC short course 040413OM, 3 months. NVQF level not stated in the sources: confirm.', ['BASICS', 'TYPING', 'WORD', 'EXCEL', 'PPT', 'OUTLOOK'], null, 1500],
        'NV-GD' => ['Graphic Design (NAVTTC style, NVQF Level 3)', 'گرافک ڈیزائن (این اے وی ٹی ٹی سی طرز)', 'certificate', 3, 'design', 'per_course', 3,
            'NAVTTC Graphic Design: 3 months, NVQF Level 3 (official course page).', ['PS', 'AI', 'CANVA'], null, 1500],
        'NV-WEB' => ['Web Development (NAVTTC style, NVQF Level 4)', 'ویب ڈیولپمنٹ (این اے وی ٹی ٹی سی طرز)', 'certificate', 6, 'programming', 'per_course', 4,
            'NAVTTC Web Development: 6 months; the course page says Level 4 but another NAVTTC listing says Level 3: confirm.', ['HTML', 'JS', 'SQL', 'PHP', 'WP', 'GIT'], null, 2000],
        'NV-CYBER' => ['Certificate in Cyber Security (NAVTTC style)', 'سائبر سیکیورٹی سرٹیفکیٹ', 'certificate', 6, 'computer', 'per_course', null,
            'NAVTTC lesson plan: 26 weeks, 520 contact hours. NVQF level not stated: confirm.', ['CCNA', 'CYBER'], null, 2000],
        'NV-PYTHON' => ['Software Development with Python (NAVTTC style)', 'پائتھون سافٹ ویئر ڈیولپمنٹ', 'certificate', 3, 'programming', 'per_course', null,
            'NAVTTC lesson plan: 12 weeks, 240 contact hours. NVQF level not stated: confirm.', ['PY', 'SQL', 'GIT'], null, 1500],
        // single-invoice short courses (language and one-month skills)
        'SPK15' => ['Spoken English (15 days)', 'انگریزی بول چال (15 دن)', 'special', 1, 'language', 'single', null, null, ['ENG-15D'], 2500, null],
        'SPK1M' => ['Spoken English (1 month)', 'انگریزی بول چال (1 ماہ)', 'special', 1, 'language', 'single', null, null, ['ENG-1M'], 4500, null],
        'ENGLISH' => ['Spoken English Language Course', 'انگریزی بول چال کورس', 'special', 3, 'language', 'per_course', null, null, ['ENG'], null, null],
        'IELTSP' => ['IELTS Preparation', 'آئیلٹس کی تیاری', 'special', 2, 'exam_prep', 'single', null, null, ['IELTS'], 15000, null],
        'ARABICP' => ['Arabic & Quran Reading', 'عربی اور قرآن ناظرہ', 'special', 2, 'language', 'per_course', null, null, ['ARABIC', 'QURAN'], null, null],
        'AIT' => ['ChatGPT & AI Tools (1 month)', 'اے آئی ٹولز (1 ماہ)', 'short_course', 1, 'computer', 'single', null, null, ['AITOOLS'], 3000, null],
        'CANVA' => ['Canva Design (1 month)', 'کینوا ڈیزائن', 'short_course', 1, 'design', 'single', null, null, ['CANVA'], 2500, null],
    ];

    /** Extra pace plan (the regular / fast track / crash plans come from CatalogSeeder). */
    public const PACE = ['intensive' => ['Intensive (3 hours/day)', 'انٹینسیو', 3]];

    /** Typed rooms added to every branch: name => [kind, seats, equipment note]. */
    public const ROOMS = [
        'Computer Lab 1' => ['computer_lab', 20, '20 PCs (Core i5, 16 GB), projector, UPS, internet, Microsoft 365 / Office 2024'],
        'Design Lab' => ['design_lab', 12, '12 workstations, colour-calibrated monitors, drawing tablets, Adobe Creative Cloud, CorelDRAW'],
        'English Classroom' => ['english_room', 25, 'Whiteboard, audio system, projector, speaking-practice corner'],
        'Workshop' => ['workshop', 12, 'Soldering stations, multimeters, mobile repair kits, CCTV training rack, wiring boards'],
    ];

    public function run(): void
    {
        foreach (DB::table('companies')->whereNull('deleted_at')->pluck('id') as $companyId) {
            self::seedFor($companyId);
        }
    }

    public static function seedFor(string $companyId): void
    {
        // fee types, pace plans, assessment components, rooms and slots (idempotent) are the base of every rate below
        CatalogSeeder::seedFor($companyId);

        DB::transaction(function () use ($companyId) {
            $now = now();
            $row = fn (array $data) => ['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'created_at' => $now, 'updated_at' => $now] + $data;

            // courses: insert new codes; the legacy demo courses only get the new descriptive columns once
            $existing = DB::table('courses')->where('company_id', $companyId)->pluck('id', 'code');
            $new = [];
            foreach (self::COURSES as $code => $c) {
                $cols = ['category' => $c[3], 'duration_value' => $c[4][0] ?? null, 'duration_unit' => $c[4][1] ?? null, 'hours_per_day' => $c[5],
                    'room_kind' => $c[6], 'software_version' => $c[7], 'nvqf_level' => $c[8]];
                if ($existing->has($code)) {
                    DB::table('courses')->where('company_id', $companyId)->where('code', $code)->whereNull('software_version')->where('is_demo', false)
                        ->update($cols + ['is_demo' => true, 'updated_at' => $now]);
                } else {
                    $new[] = $row($cols + ['code' => $code, 'name' => $c[0], 'name_ur' => $c[1], 'credit_hours' => $c[2], 'is_demo' => true]);
                }
            }
            DB::table('courses')->insert($new);

            $existingPrograms = DB::table('programs')->where('company_id', $companyId)->pluck('id', 'code');
            $newPrograms = [];
            foreach (self::PROGRAMS as $code => $p) {
                $cols = ['category' => $p[4], 'billing_mode' => $p[5], 'nvqf_level' => $p[6], 'note' => $p[7]];
                if ($existingPrograms->has($code)) {
                    DB::table('programs')->where('company_id', $companyId)->where('code', $code)->where('is_demo', false)->whereNull('note')
                        ->update($cols + ['is_demo' => true, 'updated_at' => $now]);
                } else {
                    $newPrograms[] = $row($cols + ['code' => $code, 'name' => $p[0], 'name_ur' => $p[1], 'kind' => $p[2], 'duration_months' => $p[3], 'is_demo' => true]);
                }
            }
            DB::table('programs')->insert($newPrograms);

            $course = DB::table('courses')->where('company_id', $companyId)->pluck('id', 'code');
            $program = DB::table('programs')->where('company_id', $companyId)->pluck('id', 'code');

            // programme composition: only for programmes that have no courses yet ((program, sequence) is a deferrable key)
            $linked = DB::table('program_courses')->where('company_id', $companyId)->distinct()->pluck('program_id')->flip();
            $links = [];
            foreach (self::PROGRAMS as $code => $p) {
                if ($linked->has($program[$code])) {
                    continue;
                }
                foreach ($p[8] as $i => $courseCode) {
                    $links[] = $row(['program_id' => $program[$code], 'course_id' => $course[$courseCode], 'sequence' => $i + 1]);
                }
            }
            DB::table('program_courses')->insert($links);

            $sort = (int) DB::table('pace_plans')->where('company_id', $companyId)->max('sort');
            foreach (self::PACE as $code => $p) {
                DB::table('pace_plans')->insertOrIgnore($row(['code' => $code, 'name' => $p[0], 'name_ur' => $p[1], 'hours_per_day' => $p[2], 'sort' => ++$sort]));
            }

            self::seedRates($companyId, $row, $course, $program);
            self::seedRooms($companyId);
        });
    }

    /** Sample rates: one open-ended rate per course / programme that has no rate of that fee type yet. */
    private static function seedRates(string $companyId, callable $row, $course, $program): void
    {
        $feeType = DB::table('fee_types')->where('company_id', $companyId)->pluck('id', 'code');
        $has = fn (string $type, string $scope, string $id) => DB::table('fee_rates')->where('company_id', $companyId)
            ->where('fee_type_id', $feeType[$type])->where($scope, $id)->exists();
        $rates = [];
        $add = function (string $type, string $scope, string $id, ?int $amount) use (&$rates, $row, $feeType, $has) {
            if ($amount === null || $has($type, $scope, $id)) {
                return;
            }
            $rates[] = $row(['fee_type_id' => $feeType[$type], 'course_id' => $scope === 'course_id' ? $id : null, 'program_id' => $scope === 'program_id' ? $id : null,
                'pace_plan_id' => null, 'branch_id' => null, 'amount' => number_format($amount, 2, '.', ''), 'effective_from' => self::RATE_FROM,
                'effective_to' => null, 'reason' => self::DEMO_NOTE]);
        };
        foreach (self::COURSES as $code => $c) {
            $add('tuition', 'course_id', $course[$code], $c[9]);
        }
        foreach (self::PROGRAMS as $code => $p) {
            $add('tuition', 'program_id', $program[$code], $p[9]);
            $add('diploma', 'program_id', $program[$code], $p[10]);
        }
        foreach (array_chunk($rates, 200) as $chunk) {
            DB::table('fee_rates')->insert($chunk);
        }
    }

    /** Typed rooms (computer lab, design lab, English classroom, workshop) with capacity and equipment notes for every branch. */
    public static function seedRooms(string $companyId): void
    {
        $now = now();
        foreach (DB::table('branches')->where('company_id', $companyId)->whereNull('deleted_at')->pluck('id') as $branchId) {
            foreach (self::ROOMS as $name => [$kind, $seats, $notes]) {
                DB::table('rooms')->insertOrIgnore(['id' => (string) Str::uuid7(), 'company_id' => $companyId, 'branch_id' => $branchId, 'name' => $name,
                    'kind' => $kind, 'capacity' => $seats, 'equipment_notes' => $notes, 'created_at' => $now, 'updated_at' => $now]);
            }
            // the three legacy rooms get their notes once
            DB::table('rooms')->where('company_id', $companyId)->where('branch_id', $branchId)->whereNull('equipment_notes')->where('kind', 'lab')
                ->update(['equipment_notes' => 'Computers with projector and internet', 'updated_at' => $now]);
        }
    }
}
