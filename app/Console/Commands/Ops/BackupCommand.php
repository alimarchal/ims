<?php

namespace App\Console\Commands\Ops;

use Illuminate\Console\Command;
use Illuminate\Support\Facades\File;
use RuntimeException;
use Symfony\Component\Process\Process;

/**
 * `php artisan ims:backup`: a plain pg_dump (custom format, compressed) of the IMS database into storage/app/backups, optional
 * encryption (AES-256-GCM, streamed in 1 MiB chunks, key from IMS_BACKUP_KEY or APP_KEY), retention of the newest N files.
 * Restore: `php artisan ims:backup --decrypt=<file.dump.enc>` then `pg_restore --clean --no-owner -d <db> <file.dump>`.
 * Scheduled daily (routes/console/ops.php); `ims:doctor` warns when the last backup is older than 26 hours.
 */
class BackupCommand extends Command
{
    protected $signature = 'ims:backup
        {--path= : Target folder (default storage/app/backups)}
        {--keep=14 : Keep the newest N backups, delete older ones (0 = keep all)}
        {--encrypt : Encrypt the dump (key: IMS_BACKUP_KEY, else APP_KEY)}
        {--decrypt= : Decrypt an .enc backup next to it and exit}';

    protected $description = 'Back up the database with pg_dump (optional encryption, retention)';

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
        if (($cfg['driver'] ?? null) !== 'pgsql') {
            $this->error('ims:backup supports PostgreSQL only.');

            return self::FAILURE;
        }

        $dir = rtrim((string) ($this->option('path') ?: storage_path('app/backups')), '/');
        File::ensureDirectoryExists($dir, 0700);
        $base = $dir.'/'.preg_replace('/[^A-Za-z0-9_-]/', '_', (string) $cfg['database']).'-'.now()->format('Ymd-His');
        $dump = $base.'.dump';

        $process = new Process(
            [config('ims.backup.pg_dump', 'pg_dump'), '--format=custom', '--compress=6', '--no-owner', '--no-privileges',
                '--host='.$cfg['host'], '--port='.$cfg['port'], '--username='.$cfg['username'], '--file='.$dump, (string) $cfg['database']],
            null,
            ['PGPASSWORD' => (string) ($cfg['password'] ?? ''), 'PGCONNECT_TIMEOUT' => '15'],
            null,
            3600,
        );
        $process->run();

        if (! $process->isSuccessful() || ! is_file($dump) || filesize($dump) === 0) {
            @unlink($dump);
            $this->error('pg_dump failed: '.trim($process->getErrorOutput() ?: $process->getOutput()));

            return self::FAILURE;
        }

        $final = $dump;
        if ($this->option('encrypt')) {
            $final = $dump.'.enc';
            $this->encryptFile($dump, $final);
            unlink($dump);
        }
        @chmod($final, 0600);

        $removed = $this->prune($dir, (int) $this->option('keep'));
        File::put(storage_path('app/backups-last.json'), json_encode([
            'file' => $final, 'bytes' => filesize($final), 'at' => now()->toIso8601String(), 'encrypted' => (bool) $this->option('encrypt'),
        ], JSON_PRETTY_PRINT));

        $this->info(sprintf('Backup written: %s (%s KB)%s', $final, number_format(filesize($final) / 1024, 1), $removed ? ", {$removed} old backup(s) removed" : ''));

        return self::SUCCESS;
    }

    private function prune(string $dir, int $keep): int
    {
        if ($keep <= 0) {
            return 0;
        }

        $files = glob($dir.'/*.dump*') ?: [];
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
