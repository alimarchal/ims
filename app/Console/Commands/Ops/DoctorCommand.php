<?php

namespace App\Console\Commands\Ops;

use App\Support\Database\MySqlSchema;
use App\Support\Database\Sql;
use App\Support\Install\InstallState;
use App\Support\Install\Requirements;
use Carbon\CarbonImmutable;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Throwable;

/**
 * `php artisan ims:doctor`: one-screen health check for the person running the server. Exit code 1 when anything FAILS
 * (usable from monitoring/cron), warnings do not fail. `--json` prints machine-readable rows.
 */
class DoctorCommand extends Command
{
    protected $signature = 'ims:doctor {--json : Print the checks as JSON}';

    protected $description = 'Health check: PHP extensions, database, migrations, storage, queue/scheduler heartbeats, last backup';

    /** @var list<array{name:string,status:string,detail:string}> */
    private array $rows = [];

    public function handle(): int
    {
        // database() below reports a server that cannot be reached
        $this->rows = array_values(array_filter(Requirements::check(), fn ($r) => $r['name'] !== 'database connection'));

        $this->app();
        $this->database();
        $this->storage();
        $this->heartbeats();
        $this->backup();

        if ($this->option('json')) {
            $this->line(json_encode($this->rows, JSON_PRETTY_PRINT));
        } else {
            $this->table(['Check', 'Status', 'Detail'], array_map(fn ($r) => [$r['name'], strtoupper($r['status']), $r['detail']], $this->rows));
        }

        $fails = collect($this->rows)->where('status', 'fail')->count();
        $warns = collect($this->rows)->where('status', 'warn')->count();
        $this->{$fails ? 'error' : ($warns ? 'warn' : 'info')}("{$fails} failed, {$warns} warning(s).");

        return $fails ? self::FAILURE : self::SUCCESS;
    }

    private function add(string $name, string $status, string $detail): void
    {
        $this->rows[] = ['name' => $name, 'status' => $status, 'detail' => $detail];
    }

    private function app(): void
    {
        $this->add('APP_KEY', config('app.key') ? 'pass' : 'fail', config('app.key') ? 'set' : 'missing: php artisan key:generate');
        $prod = app()->environment('production');
        $this->add('APP_DEBUG', $prod && config('app.debug') ? 'fail' : 'pass', config('app.debug') ? 'on'.($prod ? ' in production!' : ' (not production)') : 'off');
        $this->add('installed', InstallState::isInstalled() ? 'pass' : 'warn', InstallState::isInstalled() ? 'yes' : 'run php artisan ims:install');
        $this->add('queue driver', config('queue.default') === 'sync' ? 'warn' : 'pass', (string) config('queue.default'));
        if ($prod) {
            $this->add('secure session cookie', config('session.secure') ? 'pass' : 'warn', config('session.secure') ? 'yes' : 'set SESSION_SECURE_COOKIE=true behind HTTPS');
        }
    }

    private function database(): void
    {
        try {
            DB::connection()->getPdo();
        } catch (Throwable $e) {
            $this->add('database connection', 'fail', $e->getMessage());

            return;
        }

        if (Sql::isMySql()) {
            $missing = MySqlSchema::missingTriggers();
            $this->add('database triggers', $missing === [] ? 'pass' : 'fail', $missing === [] ? 'installed' : 'missing: '.implode(', ', $missing).' (run the migrations, or restore the backup with its triggers)');
        } else {
            $ext = DB::table('pg_extension')->pluck('extname')->all();
            foreach (['btree_gist', 'pg_trgm'] as $name) {
                $this->add("extension {$name}", in_array($name, $ext, true) ? 'pass' : 'fail', in_array($name, $ext, true) ? 'installed' : 'missing (run migrations as the database owner)');
            }
        }

        try {
            Artisan::call('migrate:status', ['--pending' => true]);
            $pending = substr_count(Artisan::output(), 'Pending');
            $this->add('migrations', $pending === 0 ? 'pass' : 'fail', $pending === 0 ? 'up to date' : "{$pending} pending: php artisan migrate --force");
        } catch (Throwable $e) {
            $this->add('migrations', 'fail', $e->getMessage());
        }

        if (Schema::hasTable('failed_jobs')) {
            $failed = DB::table('failed_jobs')->where('failed_at', '>=', now()->subDay())->count();
            $this->add('failed jobs (24 h)', $failed === 0 ? 'pass' : 'warn', (string) $failed.($failed ? ' (php artisan queue:failed)' : ''));
        }

        if (Schema::hasTable('jobs')) {
            $oldest = DB::table('jobs')->whereNull('reserved_at')->min('available_at');
            $lag = $oldest ? now()->getTimestamp() - (int) $oldest : 0;
            $this->add('queue backlog', $lag > 600 ? 'warn' : 'pass', $oldest ? "oldest waiting job {$lag}s" : 'empty');
        }
    }

    private function storage(): void
    {
        foreach (['storage/app/private' => storage_path('app/private'), 'storage/logs' => storage_path('logs'), 'storage/framework' => storage_path('framework')] as $label => $dir) {
            $ok = is_dir($dir) && is_writable($dir);
            $this->add("writable {$label}", $ok ? 'pass' : 'fail', $ok ? 'ok' : 'not writable by '.(function_exists('posix_getpwuid') ? (posix_getpwuid(posix_geteuid())['name'] ?? '?') : 'php'));
        }

        $free = @disk_free_space(storage_path());
        if ($free !== false) {
            $gb = $free / 1024 ** 3;
            $this->add('free disk (storage)', $gb < 1 ? 'warn' : 'pass', number_format($gb, 1).' GB');
        }
    }

    private function heartbeats(): void
    {
        foreach (['scheduler' => [storage_path('app/heartbeat-scheduler'), 180, '* * * * * php artisan schedule:run'],
            'queue worker' => [storage_path('app/heartbeat-queue'), 900, 'php artisan queue:work (systemd/supervisor)']] as $name => [$file, $max, $hint]) {
            $at = is_file($file) ? CarbonImmutable::parse(trim((string) file_get_contents($file))) : null;
            $age = $at ? now()->getTimestamp() - $at->getTimestamp() : null;
            $this->add("{$name} heartbeat", $age !== null && $age <= $max ? 'pass' : 'warn', $age === null ? "never seen: {$hint}" : "{$age}s ago".($age > $max ? " (stale: {$hint})" : ''));
        }
    }

    private function backup(): void
    {
        $file = storage_path('app/backups-last.json');
        $last = is_file($file) ? json_decode((string) file_get_contents($file), true) : null;
        if (! is_array($last) || empty($last['at'])) {
            $this->add('last backup', 'warn', 'none yet: php artisan ims:backup');

            return;
        }
        $hours = (int) floor((now()->getTimestamp() - CarbonImmutable::parse($last['at'])->getTimestamp()) / 3600);
        $exists = is_file((string) ($last['file'] ?? ''));
        $this->add('last backup', $hours <= 26 && $exists ? 'pass' : 'warn', "{$hours} h ago".($exists ? '' : ' (file missing!)').', '.number_format(((int) ($last['bytes'] ?? 0)) / 1024, 0).' KB'.(! empty($last['encrypted']) ? ', encrypted' : ''));
    }
}
