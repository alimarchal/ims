<?php

namespace Tests\Feature\Ops;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\File;
use Tests\Feature\Core\CoreTestCase;

class OperationsCommandsTest extends CoreTestCase
{
    private string $dir;

    protected function setUp(): void
    {
        parent::setUp();
        $this->dir = storage_path('framework/testing/backups-'.getmypid());
        File::deleteDirectory($this->dir);
    }

    protected function tearDown(): void
    {
        File::deleteDirectory($this->dir);
        parent::tearDown();
    }

    public function test_backup_writes_a_restorable_dump_and_keeps_only_the_newest(): void
    {
        if (! trim((string) shell_exec('command -v pg_dump'))) {
            $this->markTestSkipped('pg_dump is not installed');
        }

        File::ensureDirectoryExists($this->dir);
        foreach ([1, 2, 3] as $i) {
            touch($this->dir."/old-{$i}.dump", time() - 86400 * (10 - $i));
        }

        $this->artisan('ims:backup', ['--path' => $this->dir, '--keep' => 2])->assertSuccessful();

        $files = glob($this->dir.'/*.dump');
        $this->assertCount(2, $files, 'retention keeps the newest 2');
        $newest = collect($files)->first(fn ($f) => ! str_contains($f, 'old-'));
        $this->assertNotNull($newest);
        $this->assertStringStartsWith('PGDMP', (string) file_get_contents($newest, false, null, 0, 5), 'pg_dump custom format');
    }

    public function test_encrypted_backup_round_trips_and_detects_tampering(): void
    {
        if (! trim((string) shell_exec('command -v pg_dump'))) {
            $this->markTestSkipped('pg_dump is not installed');
        }

        $this->artisan('ims:backup', ['--path' => $this->dir, '--encrypt' => true, '--keep' => 0])->assertSuccessful();
        $enc = glob($this->dir.'/*.dump.enc')[0] ?? null;
        $this->assertNotNull($enc);
        $this->assertStringNotContainsString('PGDMP', (string) file_get_contents($enc));

        $this->artisan('ims:backup', ['--decrypt' => $enc])->assertSuccessful();
        $plain = substr($enc, 0, -4);
        $this->assertStringStartsWith('PGDMP', (string) file_get_contents($plain, false, null, 0, 5));

        // flip one byte of ciphertext: GCM refuses it
        $bytes = file_get_contents($enc);
        $bytes[100] = chr(ord($bytes[100]) ^ 1);
        file_put_contents($enc, $bytes);
        unlink($plain);
        $this->expectException(\RuntimeException::class);
        $this->artisan('ims:backup', ['--decrypt' => $enc])->run();
    }

    public function test_doctor_reports_checks_and_fails_only_on_hard_problems(): void
    {
        $this->artisan('ims:doctor', ['--json' => true])->assertExitCode(0);

        config(['app.key' => '']);
        $this->artisan('ims:doctor')->assertExitCode(1);
    }

    public function test_every_scheduled_task_is_documented_in_operations_guide(): void
    {
        $doc = (string) file_get_contents(base_path('docs/operations.md'));
        $this->artisan('schedule:list')->assertSuccessful();

        foreach (app(Schedule::class)->events() as $event) {
            $name = $event->description ?: (preg_match("/artisan'?\s+'?([\w:-]+)/", (string) $event->command, $m) ? $m[1] : (string) $event->command);
            if (str_starts_with($name, 'accounting:')) {
                continue; // the accounting package's own entries
            }
            $this->assertStringContainsString($name, $doc, "docs/operations.md does not mention {$name}");
        }
    }
}
