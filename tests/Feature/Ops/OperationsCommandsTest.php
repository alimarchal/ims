<?php

namespace Tests\Feature\Ops;

use App\Console\Commands\Ops\BackupCommand;
use App\Support\Database\Sql;
use App\Support\Install\Requirements;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\File;

uses(OperationsCommandsTestHelpers::class);

beforeEach(function () {
    $this->dir = storage_path('framework/testing/backups-'.getmypid());
    File::deleteDirectory($this->dir);
});

afterEach(function () {
    File::deleteDirectory($this->dir);
});

test('backup writes a restorable dump and keeps only the newest', function () {
    $this->needsDumpProgram();

    File::ensureDirectoryExists($this->dir);
    foreach ([1, 2, 3] as $i) {
        touch($this->dir.'/'.$this->oldName($i), time() - 86400 * (10 - $i));
    }

    $this->artisan('ims:backup', ['--path' => $this->dir, '--keep' => 2])->assertSuccessful();

    $files = glob($this->dir.'/*'.$this->extension());
    $this->assertCount(2, $files, 'retention keeps the newest 2');
    $newest = collect($files)->first(fn ($f) => ! in_array(basename($f), array_map($this->oldName(...), [1, 2, 3]), true));
    $this->assertNotNull($newest);
    $this->assertSame(0600, fileperms($newest) & 0777);
    $this->assertStringStartsWith($this->magic(), (string) file_get_contents($newest, false, null, 0, 5));

    if (Sql::isMySql()) {
        $sql = implode('', gzfile($newest));
        $this->assertStringContainsString('CREATE TABLE "students"', str_replace('`', '"', $sql));
        $this->assertSame(DB::table('information_schema.triggers')->whereRaw('trigger_schema = database()')->count(), preg_match_all('/ TRIGGER /', $sql));
        $this->assertStringNotContainsString('DEFINER=', $sql, 'restorable by any account');
        $this->assertStringNotContainsString('999999', $sql, 'readable by every client');
    }
});

test('encrypted backup round trips and detects tampering', function () {
    $this->needsDumpProgram();

    $this->artisan('ims:backup', ['--path' => $this->dir, '--encrypt' => true, '--keep' => 0])->assertSuccessful();
    $enc = glob($this->dir.'/*'.$this->extension().'.enc')[0] ?? null;
    $this->assertNotNull($enc);
    $this->assertStringStartsNotWith($this->magic(), (string) file_get_contents($enc));

    $this->artisan('ims:backup', ['--decrypt' => $enc])->assertSuccessful();
    $plain = substr($enc, 0, -4);
    $this->assertStringStartsWith($this->magic(), (string) file_get_contents($plain, false, null, 0, 5));

    // flip one byte of ciphertext: GCM refuses it
    $bytes = file_get_contents($enc);
    $bytes[100] = chr(ord($bytes[100]) ^ 1);
    file_put_contents($enc, $bytes);
    unlink($plain);
    $this->expectException(\RuntimeException::class);
    $this->artisan('ims:backup', ['--decrypt' => $enc])->run();
});

test('doctor reports checks and fails only on hard problems', function () {
    $this->artisan('ims:doctor', ['--json' => true])->assertExitCode(0);

    config(['app.key' => '']);
    $this->artisan('ims:doctor')->assertExitCode(1);
});

test('database versions the app accepts', function (string $driver, string $version, string $status) {
    $this->assertSame($status, Requirements::version($driver, $version)[1]);
})->with([
    ['pgsql', '16.4 (Debian 16.4-1)', 'pass'], ['pgsql', '19beta1', 'pass'], ['pgsql', '15.8', 'warn'], ['pgsql', '12.1', 'fail'],
    ['mariadb', '10.11.19-MariaDB', 'pass'], ['mysql', '11.4.2-MariaDB-log', 'pass'], ['mariadb', '10.6.18-MariaDB', 'warn'], ['mariadb', '10.4.28-MariaDB', 'fail'],
    ['mysql', '8.0.23', 'pass'], ['mysql', '8.4.3-0ubuntu1', 'pass'], ['mysql', '8.0.22', 'fail'], ['mysql', '5.7.44', 'fail'],
]);

test('the installer takes the database kind', function () {
    $this->artisan('ims:install', ['--db-connection' => 'sqlite', '--check' => true])->expectsOutputToContain('pgsql, mariadb, mysql')->assertExitCode(2);
});

test('every scheduled task is documented in operations guide', function () {
    $doc = (string) file_get_contents(base_path('docs/operations.md'));
    $this->artisan('schedule:list')->assertSuccessful();

    foreach (app(Schedule::class)->events() as $event) {
        $name = $event->description ?: (preg_match("/artisan'?\s+'?([\w:-]+)/", (string) $event->command, $m) ? $m[1] : (string) $event->command);
        if (str_starts_with($name, 'accounting:')) {
            continue; // the accounting package's own entries
        }
        $this->assertStringContainsString($name, $doc, "docs/operations.md does not mention {$name}");
    }
});

test('work of the night is done when the computer is switched on, once a day', function () {
    $events = fn (string $command) => collect(app(Schedule::class)->events())->filter(fn ($e) => str_contains((string) $e->command, $command));
    $due = function (string $time, string $command) use ($events): bool {
        $this->travelTo($time);

        return $events($command)->contains(fn ($e) => $e->filtersPass($this->app));
    };
    $finish = fn (string $command, int $code) => $events($command)->each(function ($e) use ($code): void {
        $e->exitCode = $code;
        $e->callAfterCallbacks($this->app);
    });

    foreach (['ims:backup', 'ims:enrollments:progress', 'ims:invoices:issue-due', 'ims:invoices:apply-late-fees', 'ims:accounting:verify'] as $command) {
        expect($events($command))->toHaveCount(1)->and($due('2027-01-05 00:05:00', $command))->toBeFalse()->and($due('2027-01-05 11:00:00', $command))->toBeTrue();
        $finish($command, 0);
        expect($due('2027-01-05 11:05:00', $command))->toBeFalse()->and($due('2027-01-08 10:00:00', $command))->toBeTrue();
        $finish($command, 1); // failed: again after an hour
        expect($due('2027-01-08 10:30:00', $command))->toBeFalse()->and($due('2027-01-08 11:05:00', $command))->toBeTrue();
    }
});

trait OperationsCommandsTestHelpers
{
    private string $dir;

    private function needsDumpProgram(): void
    {
        if (Sql::isMySql() ? BackupCommand::mySqlDump(DB::getDriverName()) === null : ! trim((string) shell_exec('command -v pg_dump'))) {
            $this->markTestSkipped('the dump program is not installed');
        }
    }

    private function extension(): string
    {
        return Sql::isMySql() ? '.sql.gz' : '.dump';
    }

    /** First bytes: pg_dump custom format or gzip. */
    private function magic(): string
    {
        return Sql::isMySql() ? "\x1f\x8b" : 'PGDMP';
    }

    private function oldName(int $i): string
    {
        return DB::getDatabaseName()."-2020010{$i}-000000".$this->extension();
    }
}
