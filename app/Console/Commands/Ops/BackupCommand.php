<?php

namespace App\Console\Commands\Ops;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\ExecutableFinder;
use Symfony\Component\Process\Process;

/**
 * `php artisan ims:backup`: a full dump of the IMS database into storage/app/backups (PostgreSQL: pg_dump custom format `.dump`;
 * MariaDB/MySQL: mariadb-dump or mysqldump as `.sql.gz`, with triggers and without DEFINER, so any account can restore it), optional
 * encryption (AES-256-GCM, streamed in 1 MiB chunks, key from IMS_BACKUP_KEY or APP_KEY), retention of the newest N files.
 * Restore: `php artisan ims:backup --decrypt=<file.enc>` when encrypted, then into an EMPTY database
 * `pg_restore --clean --if-exists --no-owner -d <db> <file.dump>` or `gunzip -c <file.sql.gz> | mariadb <db>` (or `mysql <db>`).
 * Scheduled daily (routes/console/ops.php); `ims:doctor` warns when the last backup is older than 26 hours.
 */
class BackupCommand extends Command
{
    protected $signature = 'ims:backup
        {--path= : Target folder (default storage/app/backups)}
        {--keep=14 : Keep the newest N backups, delete older ones (0 = keep all)}
        {--encrypt : Encrypt the dump (key: IMS_BACKUP_KEY, else APP_KEY)}
        {--decrypt= : Decrypt an .enc backup next to it and exit}';

    protected $description = 'Back up the database (optional encryption, retention)';

    private const MAGIC = "IMSBK1\n";

    private const CHUNK = 1048576;

    public function handle(): int
    {
        if ($file = $this->option('decrypt')) {
            $out = preg_replace('/\.enc$/', '', (string) $file);
            $this->decryptFile((string) $file, $out === $file ? $file.'.dump' : $out);
            $this->info('Decrypted to '.($out === $file ? $file.'.dump' : $out));

            return self::SUCCESS;
        }

        $cfg = config('database.connections.'.config('database.default'));
        $driver = $cfg['driver'] ?? null;
        if (! in_array($driver, ['pgsql', 'mariadb', 'mysql'], true)) {
            $this->error('ims:backup supports PostgreSQL, MariaDB and MySQL.');

            return self::FAILURE;
        }

        $dir = rtrim((string) ($this->option('path') ?: storage_path('app/backups')), '/');
        File::ensureDirectoryExists($dir, 0700);
        $name = preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $cfg['database']);
        $dump = $dir.'/'.$name.'-'.now()->format('Ymd-His').($driver === 'pgsql' ? '.dump' : '.sql.gz');

        $error = $driver === 'pgsql' ? $this->dumpPostgres($cfg, $dump) : $this->dumpMySql($cfg, $dump);
        if ($error !== null || ! is_file($dump) || filesize($dump) === 0) {
            @unlink($dump);
            $this->error('Backup failed: '.($error ?: 'the dump is empty'));

            return self::FAILURE;
        }

        $final = $dump;
        if ($this->option('encrypt')) {
            $final = $dump.'.enc';
            $this->encryptFile($dump, $final);
            unlink($dump);
        }
        @chmod($final, 0600);

        $removed = $this->prune($dir.'/'.($driver === 'pgsql' ? '*.dump*' : $name.'-[0-9]*.sql.gz*'), (int) $this->option('keep'));
        File::put(storage_path('app/backups-last.json'), json_encode([
            'file' => $final, 'bytes' => filesize($final), 'at' => now()->toIso8601String(), 'encrypted' => (bool) $this->option('encrypt'),
        ], JSON_PRETTY_PRINT));

        $this->info(sprintf('Backup written: %s (%s KB)%s', $final, number_format(filesize($final) / 1024, 1), $removed ? ", {$removed} old backup(s) removed" : ''));

        return self::SUCCESS;
    }

    /** @return ?string what went wrong */
    private function dumpPostgres(array $cfg, string $dump): ?string
    {
        $process = new Process(
            [config('ims.backup.pg_dump', 'pg_dump'), '--format=custom', '--compress=6', '--no-owner', '--no-privileges',
                '--host='.$cfg['host'], '--port='.$cfg['port'], '--username='.$cfg['username'], '--file='.$dump, (string) $cfg['database']],
            null,
            ['PGPASSWORD' => (string) ($cfg['password'] ?? ''), 'PGCONNECT_TIMEOUT' => '15'],
            null,
            3600,
        );
        $process->run();

        return $process->isSuccessful() ? null : 'pg_dump: '.trim($process->getErrorOutput() ?: $process->getOutput());
    }

    /** @return ?string what went wrong */
    private function dumpMySql(array $cfg, string $dump): ?string
    {
        $bin = self::mySqlDump($cfg['driver']);
        if ($bin === null) {
            return 'mariadb-dump / mysqldump was not found: set IMS_MYSQL_DUMP in .env to its full path';
        }

        $version = new Process([$bin, '--no-defaults', '--version']);
        $version->run();
        // Oracle's mysqldump asks for things MariaDB does not have, and writes GTID settings that only an administrator may restore
        $oracle = str_contains(strtolower($version->getOutput()), 'mariadb') ? [] : ['--column-statistics=0', '--set-gtid-purged=OFF'];

        $process = new Process(
            [$bin, '--no-defaults', '--single-transaction', '--quick', '--skip-lock-tables', '--triggers', '--hex-blob', '--no-tablespaces', '--default-character-set=utf8mb4', ...$oracle,
                ...(empty($cfg['unix_socket']) ? ['--host='.$cfg['host'], '--port='.$cfg['port'], '--protocol=TCP'] : ['--socket='.$cfg['unix_socket']]),
                ...(config('ims.backup.mysql_ssl_ca') ? ['--ssl-ca='.config('ims.backup.mysql_ssl_ca')] : []),
                '--user='.$cfg['username'], (string) $cfg['database']],
            null,
            ['MYSQL_PWD' => (string) ($cfg['password'] ?? '')],
            null,
            3600,
        );
        $process->disableOutput();

        touch($dump);
        chmod($dump, 0600);
        $gz = gzopen($dump, 'wb6');
        $line = '';
        $errors = '';
        $process->run(function (string $type, string $data) use ($gz, &$line, &$errors): void {
            if ($type === Process::ERR) {
                $errors = substr($errors.$data, -4000);

                return;
            }
            $end = strrpos($data, "\n");
            if ($end === false) {
                $line .= $data;

                return;
            }
            gzwrite($gz, self::portable($line.substr($data, 0, $end + 1)));
            $line = substr($data, $end + 1);
        });
        gzwrite($gz, self::portable($line));
        gzclose($gz);

        return $process->isSuccessful() ? null : basename($bin).': '.trim($errors);
    }

    /**
     * Whole lines of a dump without DEFINER (another server may not have that account, and naming one needs administrator rights) and
     * without MariaDB's "sandbox mode" line, which other clients refuse. Rows never start with a comment, so data is left alone.
     */
    private static function portable(string $lines): string
    {
        return (string) preg_replace(['/^(\/\*!50\d+ (?:CREATE\*\/ \/\*!50\d+ )?)DEFINER=(?:`[^`]*`|\S+?)@(?:`[^`]*`|[^\s*]+) ?/m', '/^\/\*M?!999999.*\n/m'], ['$1', ''], $lines);
    }

    /** The dump program: IMS_MYSQL_DUMP, else the first one found on the PATH or in XAMPP's folders. */
    public static function mySqlDump(string $driver): ?string
    {
        if ($path = config('ims.backup.mysql_dump')) {
            return $path;
        }
        $finder = new ExecutableFinder;
        foreach ($driver === 'mariadb' ? ['mariadb-dump', 'mysqldump'] : ['mysqldump', 'mariadb-dump'] as $name) {
            if ($found = $finder->find($name, null, ['/Applications/XAMPP/xamppfiles/bin', '/opt/lampp/bin', 'C:\\xampp\\mysql\\bin'])) {
                return $found;
            }
        }

        return null;
    }

    private function prune(string $pattern, int $keep): int
    {
        if ($keep <= 0) {
            return 0;
        }

        $files = glob($pattern) ?: [];
        usort($files, fn ($a, $b) => filemtime($b) <=> filemtime($a) ?: strcmp($b, $a));
        $old = array_slice($files, $keep);
        array_map('unlink', $old);

        return count($old);
    }

    private function key(): string
    {
        $raw = (string) (config('ims.backup.key') ?: config('app.key'));
        if ($raw === '') {
            throw new RuntimeException('No encryption key: set IMS_BACKUP_KEY (or APP_KEY).');
        }
        if (str_starts_with($raw, 'base64:')) {
            $raw = (string) base64_decode(substr($raw, 7));
        }

        return hash('sha256', 'ims-backup|'.$raw, true);
    }

    private function encryptFile(string $in, string $out): void
    {
        $key = $this->key();
        $src = fopen($in, 'rb');
        $dst = fopen($out, 'wb');
        fwrite($dst, self::MAGIC);
        $index = 0;

        while (! feof($src)) {
            $plain = (string) fread($src, self::CHUNK);
            if ($plain === '' && $index > 0) {
                break;
            }
            $nonce = random_bytes(12);
            $tag = '';
            // the chunk index and an end flag are authenticated: chunks cannot be reordered, dropped or truncated unnoticed
            $last = feof($src) ? 1 : 0;
            $cipher = openssl_encrypt($plain, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, pack('NC', $index, $last));
            fwrite($dst, $nonce.pack('NC', strlen($cipher), $last).$cipher.$tag);
            $index++;
        }

        fclose($src);
        fclose($dst);
    }

    private function decryptFile(string $in, string $out): void
    {
        $key = $this->key();
        $src = fopen($in, 'rb') ?: throw new RuntimeException("Cannot read {$in}");
        if (fread($src, strlen(self::MAGIC)) !== self::MAGIC) {
            throw new RuntimeException('Not an IMS encrypted backup.');
        }
        $dst = fopen($out, 'wb');
        $index = 0;
        $sawLast = false;

        while (($nonce = fread($src, 12)) !== '' && $nonce !== false) {
            ['len' => $len, 'last' => $last] = unpack('Nlen/Clast', (string) fread($src, 5));
            $cipher = $len > 0 ? (string) fread($src, $len) : '';
            $tag = (string) fread($src, 16);
            $plain = openssl_decrypt($cipher, 'aes-256-gcm', $key, OPENSSL_RAW_DATA, $nonce, $tag, pack('NC', $index, $last));
            if ($plain === false) {
                fclose($dst);
                @unlink($out);
                throw new RuntimeException('Backup is damaged or the key is wrong (chunk '.$index.').');
            }
            fwrite($dst, $plain);
            $index++;
            $sawLast = $last === 1;
        }

        fclose($src);
        fclose($dst);
        if (! $sawLast) {
            @unlink($out);
            throw new RuntimeException('Backup is truncated.');
        }
    }
}
