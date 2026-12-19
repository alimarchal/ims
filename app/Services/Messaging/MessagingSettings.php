<?php

namespace App\Services\Messaging;

use App\Models\Platform\Setting;
use App\Support\Tenancy\CurrentTenant;
use Carbon\Carbon;
use Carbon\CarbonImmutable;

/** Company-level messaging settings (settings table, keys `messaging.*`) with the defaults of config/messaging.php. */
final class MessagingSettings
{
    public static function company(?string $companyId = null): string
    {
        return $companyId ?? app(CurrentTenant::class)->companyId() ?? throw new \LogicException('No company in context.');
    }

    public static function get(string $key, mixed $default = null, ?string $companyId = null): mixed
    {
        $companyId = self::company($companyId);

        return Setting::allFor($companyId, null)['messaging.'.$key] ?? $default;
    }

    /** @return list<string> */
    public static function defaultChannels(?string $companyId = null): array
    {
        $v = self::get('default_channels', config('messaging.defaults.channels'), $companyId);

        return array_values(array_intersect((array) $v, ['sms', 'whatsapp', 'email']));
    }

    public static function defaultLocale(?string $companyId = null): string
    {
        $v = (string) self::get('default_locale', Setting::allFor(self::company($companyId), null)['locale.default_language'] ?? 'en', $companyId);

        return $v === 'ur' ? 'ur' : 'en';
    }

    /** @return array{start: string, end: string} */
    public static function quietHours(?string $companyId = null): array
    {
        $q = (array) self::get('quiet_hours', config('messaging.defaults.quiet_hours'), $companyId);

        return ['start' => (string) ($q['start'] ?? ''), 'end' => (string) ($q['end'] ?? '')];
    }

    public static function dailyCap(?string $companyId = null): int
    {
        return max(0, (int) self::get('daily_cap', config('messaging.defaults.daily_cap'), $companyId));
    }

    public static function timezone(?string $companyId = null): string
    {
        return (string) (Setting::allFor(self::company($companyId), null)['locale.timezone'] ?? config('app.timezone', 'Asia/Karachi'));
    }

    /** Is "now" inside the quiet hours window (may wrap midnight)? Empty start/end = never quiet. */
    public static function inQuietHours(\DateTimeInterface $now, ?string $companyId = null): bool
    {
        ['start' => $s, 'end' => $e] = self::quietHours($companyId);

        if ($s === '' || $e === '' || $s === $e) {
            return false;
        }

        $local = CarbonImmutable::instance(Carbon::instance($now))->setTimezone(self::timezone($companyId))->format('H:i');

        return $s < $e ? ($local >= $s && $local < $e) : ($local >= $s || $local < $e);
    }
}
