<?php

/**
 * Makes the demo database presentable for screenshots: a neutral institute name, "example" addresses, a logo, a signature and
 * drawn portraits (scripts/guide/demo_pictures.py). Run after `ims:demo` and seed_extras.php; safe to run again.
 *
 *   LARAVEL_STORAGE_PATH=/tmp/guide-storage DB_DATABASE=ims_guide php scripts/guide/neutral_demo.php /folder/with/pictures
 *
 * Issued certificates and the audit log stay as they are (the database protects them): issue new ones for the pictures.
 * Only for a database whose name starts with ims_guide. The storage path keeps the pictures out of the real storage folder.
 */

use App\Models\Platform\Setting;
use App\Models\Student\Student;
use App\Services\Certificates\CertificateData;
use App\Services\Certificates\CertificatePreview;
use App\Services\Certificates\CertificateRenderer;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Students\StudentFiles;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Contracts\Console\Kernel;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;
use Illuminate\Support\Facades\Storage;

require __DIR__.'/../../vendor/autoload.php';
$app = require __DIR__.'/../../bootstrap/app.php';
$app->make(Kernel::class)->bootstrap();

$database = DB::connection()->getDatabaseName();
if (! str_starts_with($database, 'ims_guide') || ! getenv('LARAVEL_STORAGE_PATH')) {
    exit("refused: {$database} is not a guide database, or LARAVEL_STORAGE_PATH is not set\n");
}
$pictures = $argv[1] ?? exit("usage: neutral_demo.php <folder with pictures>\n");

$words = [
    'DEMO Institute of Information Technology' => 'Example Institute of Information Technology',
    'DEMO-INSTITUTE' => 'EXAMPLE-INSTITUTE', '@demo.test' => '@example.com', ' (DEMO)' => '', 'DEMO:' => 'EIIT:',
    'DEMO sample rate (PKR) - replace with your own' => 'Rate of this session', 'DEMO sample rate - replace with your own' => 'Rate of this session',
    'Demo Owner' => 'Institute Owner', 'QA Pay 1 GD' => 'Bilal Shah', 'QA Pay 1' => 'Hina Aslam',
];
$columns = [
    'fee_rates' => ['reason'], 'message_outbox' => ['body', 'payload'], 'online_links' => ['name'], 'settings' => ['value'], 'users' => ['name', 'email'],
    'branches' => ['name'], 'companies' => ['name'],
    'accounting_companies' => ['name', 'code'], 'accounting_branches' => ['name'], 'accounting_voucher_types' => ['description'],
    'payroll_profiles' => ['name'],
];
$replace = fn (string $text): string => strtr($text, $words); // longest first
DB::transaction(function () use ($columns, $words, $replace) {
    foreach ($columns as $table => $names) {
        foreach ($names as $column) {
            $rows = DB::table($table)->where(function ($q) use ($column, $words) {
                foreach (array_keys($words) as $w) {
                    $q->orWhereRaw("\"{$column}\"::text like ?", ["%{$w}%"]);
                }
            })->get(['id', $column]);
            foreach ($rows as $r) {
                DB::table($table)->where('id', $r->id)->update([$column => $replace($r->{$column})]);
            }
        }
    }
});

$company = DB::table('companies')->first();
Storage::disk('public')->put('logos/example.png', file_get_contents("{$pictures}/logo.png"));
DB::table('companies')->where('id', $company->id)->update([
    'short_name' => 'EIIT', 'logo_path' => 'logos/example.png', 'phone' => '+92-5822-000000', 'email' => 'info@example.com', 'website' => 'https://www.example.com', 'address' => '12 Example Road, Muzaffarabad',
]);
DB::table('branches')->where('code', 'MAIN')->update(['phone' => '05822-000001', 'email' => 'main@example.com', 'address' => '12 Example Road, Muzaffarabad']);
DB::table('branches')->where('code', 'GD')->update(['phone' => '05822-000002', 'email' => 'gd@example.com', 'address' => '3 Sample Bazaar, Garhi Dupatta']);

$signature = "certificates/{$company->id}/branding/00000000-0000-4000-8000-000000000001.png"; // where the settings page stores it
Storage::disk('local')->put($signature, file_get_contents("{$pictures}/signature.png"));
app(CurrentTenant::class)->runAs($company->id, null, function () use ($signature) {
    Setting::put('certificates.signers', [
        ['name' => 'Director Name', 'title' => 'Director', 'image' => 'local:'.$signature],
        ['name' => 'Controller Name', 'title' => 'Controller of Examinations', 'image' => 'local:'.$signature],
    ]);
    Setting::put('certificates.registration_text', 'Example registration line, Reg. No. 0000');
});

$photos = 0;
$owner = DB::table('users')->where('email', 'owner@example.com')->value('id');
foreach (DB::table('branches')->pluck('id') as $branch) {
    app(CurrentTenant::class)->runAs($company->id, $branch, function () use ($pictures, $owner, &$photos) {
        foreach (Student::query()->doesntHave('documents')->orderBy('admission_no')->get() as $i => $s) {
            $sex = $s->gender instanceof BackedEnum ? $s->gender->value : (string) $s->gender;
            $file = "{$pictures}/".($sex === 'female' ? 'female' : 'male').'-'.(crc32($s->admission_no) % 8 + 1).'.jpg';
            StudentFiles::store($s, 'photo', new UploadedFile($file, basename($file), 'image/jpeg', null, true), $owner);
            $photos++;
        }
    });
}
// the design gallery shows one fixed sample: draw it again with the neutral names (only in this storage folder)
$sample = CertificateData::sample();
$fields = array_replace(get_object_vars($sample), [
    'instituteName' => 'Example Institute of Information Technology', 'instituteNameUr' => null, 'holderName' => 'Ayesha Khan', 'fatherName' => 'Muhammad Aslam Khan',
    'serialNo' => 'EIIT-26-000123', 'signers' => [['name' => 'Director Name', 'title' => 'Director'], ['name' => 'Controller Name', 'title' => 'Controller of Examinations']],
    'registrationText' => 'Example registration line, Reg. No. 0000', 'address' => '12 Example Road, Muzaffarabad', 'phones' => ['05822-000001'], 'verifyUrl' => 'https://www.example.com/c/AB12CD34',
]);
foreach (CertificateTemplates::all() as $template) {
    $png = (new CertificatePreview)->thumbnail($template['key']);
    if (str_ends_with($png, '.png')) {
        file_put_contents($pdf = tempnam(sys_get_temp_dir(), 'thumb'), (new CertificateRenderer)->pdf(new CertificateData(...$fields), $template['key']));
        Process::run(['pdftoppm', '-png', '-singlefile', '-r', '70', $pdf, substr($png, 0, -4)])->throw();
        unlink($pdf);
    }
}
echo "{$database}: neutral names, logo, {$photos} photos\n";
