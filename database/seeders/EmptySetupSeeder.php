<?php

namespace Database\Seeders;

use App\Actions\CreateCompanyWithDefaults;
use App\Services\Certificates\CertificateTemplates;
use App\Services\Certificates\TemplateRegistry;
use App\Services\Messaging\RuleDefaults;
use App\Support\Install\InstallState;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use InvalidArgumentException;

/**
 * A real, EMPTY setup (`php artisan migrate:fresh --seed --empty`): one institute with its head office and owner login, and all
 * master data: form lists, holidays, courses, programmes, fee types and rates, pace plans, rooms, slots, discount schemes, message
 * templates and reminder rules, certificate designs, accounting books (chart and periods, no entries). No people, no documents, no money.
 *
 * The institute and owner come from config('ims.setup') (IMS_SETUP_* in .env, or the options of ims:fresh). Without a password a
 * random temporary one is printed once and must be changed at the first sign-in. Safe to run again: existing institutes only get
 * the master data they miss.
 */
class EmptySetupSeeder extends Seeder
{
    public function run(): void
    {
        $setup = self::setup();
        $created = null;

        if (! DB::table('companies')->whereNull('deleted_at')->exists()) {
            $password = $setup['owner_password'];
            $temporary = $password === null;
            $password ??= Str::password(12, symbols: false);

            app(CreateCompanyWithDefaults::class)([
                'name' => $setup['company'],
                'short_name' => $setup['short_name'],
                'city' => $setup['city'],
                'branch_name' => $setup['branch_name'],
                'branch_code' => $setup['branch_code'],
                'owner_name' => $setup['owner_name'],
                'owner_email' => $setup['owner_email'],
                'owner_password' => $password,
                'owner_password_is_temporary' => $temporary,
            ]);
            $created = [$setup['company'], $setup['owner_email'], $temporary ? $password : '(the one you chose)', $temporary];
        }

        foreach (DB::table('companies')->whereNull('deleted_at')->pluck('id') as $companyId) {
            self::masterData((string) $companyId);
        }

        // the queued hook would do this once a worker runs; here the books must be ready at the first sign-in
        Artisan::call('ims:accounting:provision');

        if (! app()->runningUnitTests() && ! InstallState::isInstalled()) {
            InstallState::markInstalled();
        }

        if ($created !== null) {
            $this->command?->newLine();
            $this->command?->info('Empty institute ready: master data only, no students and no money.');
            $this->command?->table(['Institute', 'Owner e-mail', 'Password'], [array_slice($created, 0, 3)]);
            if ($created[3]) {
                $this->command?->warn('This temporary password is shown only once and must be changed at the first sign-in.');
            }
        }
    }

    /** Everything a new institute needs before the first admission. Idempotent. */
    public static function masterData(string $companyId): void
    {
        LookupSeeder::seedFor($companyId);
        HolidaySeeder::seedFor($companyId);
        TechnicalCatalogSeeder::seedFor($companyId); // includes CatalogSeeder: fee types, rates, discounts, pace plans, rooms, slots
        RuleDefaults::ensure($companyId);            // message templates + reminder rules

        app(CurrentTenant::class)->runAs($companyId, null, function (): void {
            foreach (CertificateTemplates::keys() as $key) {
                app(TemplateRegistry::class)->ensure($key);
            }
        });
    }

    /**
     * The validated institute / owner settings.
     *
     * @return array{company:string, short_name:?string, city:?string, branch_name:string, branch_code:string, owner_name:string, owner_email:string, owner_password:?string}
     *
     * @throws InvalidArgumentException
     */
    public static function setup(): array
    {
        $get = function (string $key, ?string $default = null): ?string {
            $v = trim((string) config('ims.setup.'.$key));

            return $v !== '' ? $v : $default;
        };
        $app = (string) config('app.name');

        $setup = [
            'company' => $get('company', in_array($app, ['', 'Laravel', 'IMS'], true) ? 'My Institute' : $app),
            'short_name' => $get('short_name'),
            'city' => $get('city'),
            'branch_name' => $get('branch_name', 'Head Office'),
            'branch_code' => $get('branch_code', 'HO'),
            'owner_name' => $get('owner_name', 'Owner'),
            'owner_email' => $get('owner_email', 'owner@ims.test'),
            'owner_password' => $get('owner_password'),
        ];

        if (filter_var($setup['owner_email'], FILTER_VALIDATE_EMAIL) === false) {
            throw new InvalidArgumentException('The owner e-mail "'.$setup['owner_email'].'" is not valid (IMS_SETUP_OWNER_EMAIL or --owner-email).');
        }
        if ($setup['owner_password'] !== null && mb_strlen($setup['owner_password']) < 8) {
            throw new InvalidArgumentException('The owner password needs at least 8 characters (IMS_SETUP_OWNER_PASSWORD or --owner-password).');
        }

        return $setup;
    }
}
