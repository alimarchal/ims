<?php

namespace App\Console\Commands;

use App\Actions\CreateCompanyWithDefaults;
use App\Models\Company;
use App\Support\Install\InstallState;
use App\Support\Install\Requirements;
use App\Support\Rbac\DefaultRoles;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;

use function Laravel\Prompts\password;
use function Laravel\Prompts\text;

/**
 * One-shot, re-runnable installer:
 *   1. requirements check   2. .env (APP_KEY, DB_* from flags)   3. migrate + accounting triggers   4. roles & permissions
 *   5. first institute + owner (skipped when an institute already exists)   6. storage link + installed marker
 * Non-interactive: php artisan ims:install -n --db-connection=mariadb --db-database=ims --db-username=ims --db-password=secret \
 *   --company="Moon Creations School of IT" --short-name=MCSIT --owner-name="Owner" --owner-email=owner@example.com --owner-password=...
 */
class InstallCommand extends Command
{
    protected $signature = 'ims:install
        {--check : Only check requirements}
        {--db-connection= : pgsql, mariadb or mysql (default: the one in .env)}
        {--db-host=} {--db-port=} {--db-database=} {--db-username=} {--db-password=}
        {--company= : First institute name}
        {--short-name=}
        {--city=}
        {--branch-name=Head Office}
        {--branch-code=HO}
        {--owner-name=} {--owner-email=} {--owner-password=}
        {--with-catalog : Also load the DEMO technical course catalogue (courses, programmes, sample fees, typed rooms)}
        {--skip-company : Do not create the first institute}';

    protected $description = 'Install or repair IMS: requirements, .env, migrations, roles, first institute';

    /** supported databases and their usual port */
    private const PORTS = ['pgsql' => '5432', 'mariadb' => '3306', 'mysql' => '3306'];

    public function handle(CreateCompanyWithDefaults $create): int
    {
        $this->components->info('IMS installer '.config('ims.version'));

        $env = $this->databaseSettings();
        if ($env === null) {
            $this->error('--db-connection must be '.implode(', ', array_keys(self::PORTS)).'.');

            return self::INVALID;
        }

        $checks = Requirements::check();
        $this->table(['Requirement', 'Status', 'Detail'], array_map(fn ($c) => [$c['name'], strtoupper($c['status']), $c['detail']], $checks));

        if (collect($checks)->contains('status', 'fail')) {
            $this->error('Fix the failed requirements and run the installer again.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            return self::SUCCESS;
        }

        $this->writeEnv($env);

        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->error('Cannot connect to the database: '.$e->getMessage());

            return self::FAILURE;
        }

        $this->components->task('Migrating database', fn () => Artisan::call('migrate', ['--force' => true]) === 0);
        // triggers and views of the accounting package: migrations create them once, an update of the package needs them again
        $this->components->task('Accounting database rules', fn () => Artisan::call('accounting:sync-db-objects') === 0);
        $this->components->task('Roles and permissions', fn () => (bool) DefaultRoles::sync());

        if (! $this->option('skip-company')) {
            $result = $this->firstCompany($create);
            if ($result !== self::SUCCESS) {
                return $result;
            }
        }

        if (Company::query()->exists()) {
            // books for every institute now (idempotent repair on re-runs); the queued hook would do it once a worker runs
            $this->components->task('Accounting books', fn () => Artisan::call('ims:accounting:provision') === 0);
        }

        if (! is_link(public_path('storage')) && ! file_exists(public_path('storage'))) {
            $this->components->task('Storage link', fn () => Artisan::call('storage:link') === 0);
        }

        InstallState::markInstalled();
        $this->components->info('IMS is installed. Start the server and sign in with the owner account.');

        return self::SUCCESS;
    }

    private function firstCompany(CreateCompanyWithDefaults $create): int
    {
        if (Company::query()->exists()) {
            $this->components->twoColumnDetail('First institute', 'already present, skipped');

            return self::SUCCESS;
        }

        $interactive = $this->input->isInteractive();
        $value = fn (string $opt, string $label) => $this->option($opt) ?: ($interactive ? text($label, required: true) : null);

        $data = [
            'name' => $value('company', 'Institute name'),
            'short_name' => $this->option('short-name') ?: ($interactive ? text('Short name (e.g. MCSIT)') : null),
            'city' => $this->option('city'),
            'branch_name' => $this->option('branch-name'),
            'branch_code' => $this->option('branch-code'),
            'owner_name' => $value('owner-name', 'Owner full name'),
            'owner_email' => $value('owner-email', 'Owner e-mail'),
            'with_catalog' => (bool) $this->option('with-catalog'),
        ];
        $password = $this->option('owner-password') ?: ($interactive ? password('Owner password (min 8)', required: true) : null);

        if (empty($data['name']) || empty($data['owner_name']) || empty($data['owner_email'])) {
            $this->error('Pass --company, --owner-name and --owner-email (or use --skip-company).');

            return self::INVALID;
        }

        $data['owner_password'] = $password ?? Str::password(12, symbols: false);
        $data['owner_password_is_temporary'] = $password === null;

        try {
            $result = $create($data);
        } catch (ValidationException $e) {
            $this->error(collect($e->errors())->flatten()->implode(' '));

            return self::FAILURE;
        }

        $this->components->twoColumnDetail('First institute', $result['company']->name.' / '.$result['owner']->email);

        // The sign-in page shows APP_NAME before anyone is signed in: brand it with the institute set up here.
        if (in_array((string) config('app.name'), ['', 'Laravel', 'IMS'], true)) {
            $brand = (string) $result['company']->name;
            config(['app.name' => $brand]);
            $this->putEnv(['APP_NAME' => $brand]);
        }

        if ($password === null) {
            $this->warn("Temporary owner password: {$data['owner_password']} (must be changed at first sign-in)");
        }

        return self::SUCCESS;
    }

    /**
     * Use the --db-* flags from now on. A new database kind gets its usual port unless --db-port is given.
     *
     * @return array<string, string>|null the DB_* lines for .env, null = unknown --db-connection
     */
    private function databaseSettings(): ?array
    {
        $current = (string) config('database.default');
        $connection = $this->option('db-connection') ?? (isset(self::PORTS[$current]) ? $current : 'pgsql');
        if (! isset(self::PORTS[$connection])) {
            return null;
        }

        $values = array_filter([
            'host' => $this->option('db-host'),
            'port' => $this->option('db-port') ?? ($connection !== $current ? self::PORTS[$connection] : null),
            'database' => $this->option('db-database'),
            'username' => $this->option('db-username'),
            'password' => $this->option('db-password'),
        ], fn ($v) => $v !== null);
        if ($values === [] && $connection === $current) {
            return [];
        }

        $set = ['DB_CONNECTION' => $connection];
        foreach ($values as $key => $value) {
            $set['DB_'.strtoupper($key)] = (string) $value;
            config(["database.connections.{$connection}.{$key}" => $value]);
        }
        config(['database.default' => $connection]);
        DB::purge();

        return $set;
    }

    /**
     * Create .env from .env.example, set APP_KEY and the given DB_* lines.
     *
     * @param  array<string, string>  $set
     */
    private function writeEnv(array $set): void
    {
        $path = base_path('.env');

        if (! file_exists($path) && file_exists(base_path('.env.example'))) {
            copy(base_path('.env.example'), $path);
        }

        if (empty(config('app.key'))) {
            $key = 'base64:'.base64_encode(random_bytes(32));
            $set['APP_KEY'] = $key;
            config(['app.key' => $key]);
        }

        $this->putEnv($set);
    }

    /** Write KEY=value pairs into .env (replacing existing or commented lines). */
    private function putEnv(array $set): void
    {
        $path = base_path('.env');

        // tests exercise the installer against the developer's own .env: never rewrite it there
        if ($set === [] || ! is_writable(dirname($path)) || app()->runningUnitTests()) {
            return;
        }

        $env = file_exists($path) ? (string) file_get_contents($path) : '';
        foreach ($set as $key => $value) {
            $line = $key.'='.(preg_match('/[\s#"\'$]/', (string) $value) ? '"'.addcslashes((string) $value, '"\\$').'"' : $value);
            $env = preg_match("/^#?\s*{$key}=.*$/m", $env)
                ? preg_replace("/^#?\s*{$key}=.*$/m", str_replace('$', '\$', $line), $env, 1)
                : rtrim($env)."\n{$line}\n";
        }

        file_put_contents($path, $env);
        $this->components->twoColumnDetail('.env', 'updated ('.implode(', ', array_keys($set)).')');
    }
}
