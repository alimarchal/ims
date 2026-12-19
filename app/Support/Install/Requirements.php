<?php

namespace App\Support\Install;

use Illuminate\Support\Facades\DB;
use Throwable;

/** Server requirement checks (pass | warn | fail) shared by ims:install and bin/install.sh. */
final class Requirements
{
    /** @return list<array{name:string,status:string,detail:string}> */
    public static function check(): array
    {
        $out = [];
        $out[] = self::row('PHP >= 8.3', version_compare(PHP_VERSION, '8.3.0', '>=') ? 'pass' : 'fail', PHP_VERSION);

        foreach (['pdo_pgsql', 'mbstring', 'intl', 'openssl', 'fileinfo', 'ctype', 'json', 'xml', 'curl', 'zip'] as $ext) {
            $out[] = self::row("ext-{$ext}", extension_loaded($ext) ? 'pass' : 'fail', extension_loaded($ext) ? 'loaded' : 'missing');
        }

        $out[] = self::row('ext-gd or imagick', extension_loaded('gd') || extension_loaded('imagick') ? 'pass' : 'warn', 'images, PDFs');
        $out[] = self::row('ext-bcmath', extension_loaded('bcmath') ? 'pass' : 'warn', extension_loaded('bcmath') ? 'loaded' : 'recommended for money maths');

        foreach (['storage', 'bootstrap/cache'] as $dir) {
            $out[] = self::row("writable {$dir}", is_writable(base_path($dir)) ? 'pass' : 'fail', base_path($dir));
        }

        $out[] = self::row('built assets (public/build)', is_file(public_path('build/manifest.json')) ? 'pass' : 'warn', 'run: npm ci && npm run build');

        try {
            $version = (string) DB::selectOne('SHOW server_version')->server_version;
            $major = (int) $version;
            $out[] = self::row('PostgreSQL >= 16', $major >= 16 ? 'pass' : ($major >= 13 ? 'warn' : 'fail'), $version);
        } catch (Throwable) {
            $out[] = self::row('PostgreSQL >= 16', 'warn', 'not reachable yet (set --db-* flags)');
        }

        return $out;
    }

    private static function row(string $name, string $status, string $detail): array
    {
        return ['name' => $name, 'status' => $status, 'detail' => $detail];
    }
}
