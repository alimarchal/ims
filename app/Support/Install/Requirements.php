<?php

namespace App\Support\Install;

use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;
use Throwable;

/** Server requirement checks (pass | warn | fail) shared by ims:install, ims:doctor and bin/install.sh. */
final class Requirements
{
    /** @return list<array{name:string,status:string,detail:string}> */
    public static function check(): array
    {
        $out = [];
        $out[] = self::row('PHP >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>=') ? 'pass' : 'fail', PHP_VERSION);

        $pdo = self::driver() === 'pgsql' ? 'pdo_pgsql' : 'pdo_mysql';
        foreach ([$pdo, 'mbstring', 'intl', 'openssl', 'fileinfo', 'ctype', 'json', 'xml', 'dom', 'curl', 'zip', 'tokenizer'] as $ext) {
            $out[] = self::row("ext-{$ext}", extension_loaded($ext) ? 'pass' : 'fail', extension_loaded($ext) ? 'loaded' : 'missing');
        }

        // gd: QR codes, photo resize and mPDF images (imagick is not used by the app)
        $out[] = self::row('ext-gd', extension_loaded('gd') ? 'pass' : 'fail', extension_loaded('gd') ? 'loaded' : 'missing (photos, QR, PDFs)');

        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $out[] = self::row("writable {$dir}", is_writable(base_path($dir)) ? 'pass' : 'fail', base_path($dir));
        }

        $out[] = self::row('built assets (public/build)', is_file(public_path('build/manifest.json')) ? 'pass' : 'warn', 'run: npm ci && npm run build');

        return [...$out, ...self::database()];
    }

    /** @return list<array{name:string,status:string,detail:string}> the server's version and, on MariaDB/MySQL, the right to create triggers */
    public static function database(): array
    {
        if (! in_array(self::driver(), ['pgsql', 'mariadb', 'mysql'], true)) {
            return [self::row('database', 'fail', 'DB_CONNECTION='.config('database.default').' is not supported: use pgsql, mariadb or mysql')];
        }

        try {
            $version = (string) (Sql::isMySql() ? DB::scalar('SELECT version()') : DB::scalar('SHOW server_version'));
        } catch (Throwable $e) {
            return [self::row('database connection', 'warn', 'not reachable yet (set --db-* flags): '.$e->getMessage())];
        }

        [$name, $status] = self::version(self::driver(), $version);

        return [self::row($name, $status, $version), ...(Sql::isMySql() ? [self::triggerRight()] : [])];
    }

    /** @return array{0: string, 1: string} check name and status of a server version */
    public static function version(string $driver, string $version): array
    {
        $atLeast = fn (string $min) => version_compare((string) preg_replace('/^(\d+(\.\d+)*).*$/s', '$1', $version), $min, '>=');

        return match (true) {
            $driver === 'pgsql' => ['PostgreSQL >= 16', $atLeast('16') ? 'pass' : ($atLeast('13') ? 'warn' : 'fail')],
            str_contains(strtolower($version), 'mariadb') => ['MariaDB >= 10.11', $atLeast('10.11') ? 'pass' : ($atLeast('10.6') ? 'warn' : 'fail')],
            default => ['MySQL >= 8.0.23', $atLeast('8.0.23') ? 'pass' : 'fail'],
        };
    }

    /** With the binary log on, MariaDB/MySQL let only an administrator create triggers (error 1419), which installing and restoring need. */
    private static function triggerRight(): array
    {
        $log = DB::selectOne('SELECT @@log_bin AS active, @@log_bin_trust_function_creators AS trusted');
        if (! $log->active || $log->trusted) {
            return self::row('may create triggers', 'pass', $log->active ? 'log_bin_trust_function_creators is on' : 'binary log is off');
        }

        $grants = implode("\n", array_map(fn ($g) => (string) current((array) $g), DB::select('SHOW GRANTS')));
        if (preg_match('/\bSUPER\b|ALL PRIVILEGES ON \*\.\*/', $grants)) {
            return self::row('may create triggers', 'pass', 'administrator account');
        }

        $installed = DB::table('information_schema.triggers')->whereRaw('trigger_schema = database()')->exists();

        return self::row('may create triggers', $installed ? 'warn' : 'fail', 'the binary log is on: as the database administrator run SET GLOBAL log_bin_trust_function_creators = 1; '
            .'and add log_bin_trust_function_creators = 1 under [mysqld] in my.cnf'.($installed ? ' (needed for the next upgrade or restore)' : ''));
    }

    private static function driver(): string
    {
        return (string) config('database.connections.'.config('database.default').'.driver');
    }

    /** @return array{name:string,status:string,detail:string} */
    private static function row(string $name, string $status, string $detail): array
    {
        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }
}
