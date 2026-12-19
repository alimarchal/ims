<?php

namespace App\Services\Certificates;

/**
 * Tamper evidence for the legal snapshot: HMAC-SHA256 over the canonical (key-sorted) JSON of everything printed, keyed from the
 * application key. The first 12 hex digits are printed on the certificate as a short fingerprint (XXXX-XXXX-XXXX); the full value
 * is stored inside the snapshot. If someone edits the stored record the recomputed value no longer matches.
 */
final class SnapshotSigner
{
    /** @param array<string, mixed> $snapshot */
    public static function sign(array $snapshot): string
    {
        unset($snapshot['hmac']);
        unset($snapshot['opts']['hmac']);

        return hash_hmac('sha256', self::canonical($snapshot), self::key());
    }

    /** "7F3A-92BC-10DE" */
    public static function short(string $hmac): string
    {
        return strtoupper(implode('-', str_split(substr($hmac, 0, 12), 4)));
    }

    /** @param array<string, mixed> $snapshot */
    public static function valid(array $snapshot): bool
    {
        $stored = (string) ($snapshot['hmac'] ?? '');

        return $stored !== '' && hash_equals($stored, self::sign($snapshot));
    }

    /** Adds `hmac` and the printed short form to a freshly built snapshot. @param array<string, mixed> $snapshot @return array<string, mixed> */
    public static function seal(array $snapshot): array
    {
        $hmac = self::sign($snapshot);
        $snapshot['hmac'] = $hmac;
        $snapshot['opts']['hmac'] = self::short($hmac);

        return $snapshot;
    }

    private static function key(): string
    {
        return hash_hmac('sha256', 'ims-certificate-snapshot-v1', (string) config('app.key', 'ims'));
    }

    private static function canonical(mixed $v): string
    {
        return (string) json_encode(self::sorted($v), JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PRESERVE_ZERO_FRACTION);
    }

    private static function sorted(mixed $v): mixed
    {
        if (! is_array($v)) {
            return is_int($v) || is_float($v) ? (string) $v : $v; // 1, 1.0 and "1" must sign alike (jsonb returns 1.0 as 1)
        }

        $isList = array_is_list($v);
        $v = array_map(fn ($x) => self::sorted($x), $v);

        if (! $isList) {
            ksort($v);
        }

        return $v;
    }
}
