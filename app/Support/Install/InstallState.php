<?php

namespace App\Support\Install;

/** Installed = storage/app/installed.json exists (written by ims:install), or IMS_INSTALLED forces it. Memoised per process. */
final class InstallState
{
    private static ?bool $installed = null;

    public static function isInstalled(): bool
    {
        $forced = config('ims.installed');

        if ($forced !== null && $forced !== '') {
            return filter_var($forced, FILTER_VALIDATE_BOOLEAN);
        }

        if (app()->runningUnitTests()) {
            return true;
        }

        return self::$installed ??= is_file((string) config('ims.installed_marker'));
    }

    public static function markInstalled(array $info = []): void
    {
        $path = (string) config('ims.installed_marker');
        @mkdir(dirname($path), 0775, true);
        file_put_contents($path, json_encode(['installed_at' => now()->toIso8601String(), 'version' => config('ims.version')] + $info, JSON_PRETTY_PRINT));
        self::$installed = true;
    }

    public static function reset(): void
    {
        self::$installed = null;
    }
}
