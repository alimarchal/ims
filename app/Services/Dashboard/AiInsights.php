<?php

namespace App\Services\Dashboard;

use Illuminate\Support\Facades\Cache;

/**
 * Optional "AI insights" card. Shown ONLY when the messaging module ships an insight writer (config modules.dashboard.ai_provider,
 * a class with `enabled(): bool` and `insights(array $summary, string $locale): array<string>`) and it is enabled.
 * The writer receives aggregate numbers only (KPIs), never student names or contact data. Failures simply hide the card.
 */
final class AiInsights
{
    public static function available(): bool
    {
        $class = (string) config('modules.dashboard.ai_provider');

        if ($class === '' || ! class_exists($class) || ! method_exists($class, 'insights')) {
            return false;
        }

        try {
            $provider = app($class);

            return ! method_exists($provider, 'enabled') || (bool) $provider->enabled();
        } catch (\Throwable) {
            return false;
        }
    }

    /** @param array<string, mixed> $dashboard @return list<string> */
    public static function lines(DashboardScope $scope, array $dashboard, string $locale): array
    {
        if (! self::available() || ! in_array($scope->kind, ['owner', 'manager'], true)) {
            return [];
        }

        return Cache::remember($scope->cacheKey(':ai:'.$locale), 1800, function () use ($dashboard, $locale) {
            try {
                $summary = ['kpis' => $dashboard['kpis'] ?? [], 'ageing' => $dashboard['ageing'] ?? [], 'admissions_by_month' => $dashboard['admissions']['months'] ?? []];
                $lines = app((string) config('modules.dashboard.ai_provider'))->insights($summary, $locale);

                return array_values(array_slice(array_map(fn ($l) => mb_substr(strip_tags((string) $l), 0, 280), (array) $lines), 0, 5));
            } catch (\Throwable) {
                return [];
            }
        });
    }
}
