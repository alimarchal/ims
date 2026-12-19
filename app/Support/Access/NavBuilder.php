<?php

namespace App\Support\Access;

use App\Models\User;
use App\Support\Rbac\PermissionCatalog;

/**
 * Server-built menu: config/modules/*.php 'nav' entries, filtered by the user's permissions. At most 7 groups.
 * The menu is NEVER the security boundary: every route carries its own `permission:` middleware.
 */
final class NavBuilder
{
    /** Fixed group catalogue (order + labels). Modules place items into these keys; unknown keys fall into 'settings'. */
    public const GROUPS = [
        'overview' => ['label' => ['en' => 'Overview', 'ur' => 'جائزہ'], 'order' => 10],
        'students' => ['label' => ['en' => 'Students', 'ur' => 'طلبہ'], 'order' => 20],
        'academics' => ['label' => ['en' => 'Academics', 'ur' => 'تعلیم'], 'order' => 30],
        'fees' => ['label' => ['en' => 'Fees & Billing', 'ur' => 'فیس اور بلنگ'], 'order' => 40],
        'accounts' => ['label' => ['en' => 'Accounts', 'ur' => 'حسابات'], 'order' => 50],
        'messages' => ['label' => ['en' => 'Messages', 'ur' => 'پیغامات'], 'order' => 60],
        'settings' => ['label' => ['en' => 'Settings & Admin', 'ur' => 'ترتیبات اور انتظامیہ'], 'order' => 70],
    ];

    public const MAX_GROUPS = 7;

    /** @return list<array{key:string,label:array{en:string,ur:string},items:list<array<string,mixed>>}> */
    public static function build(?User $user): array
    {
        if ($user === null) {
            return [];
        }

        $groups = self::GROUPS;
        foreach (PermissionCatalog::navGroups() as $key => $override) {
            if (isset($groups[$key])) {
                $groups[$key] = array_merge($groups[$key], array_intersect_key($override, ['label' => 1, 'order' => 1]));
            }
        }

        $buckets = [];

        foreach (PermissionCatalog::navEntries() as $entry) {
            $permission = $entry['permission'] ?? null;

            if (is_string($permission) && $permission !== '' && ! $user->can($permission)) {
                continue;
            }

            if (is_array($permission) && $permission !== []) {
                // any-of: publish the one the user holds, so the client-side filter keeps the item too
                $permission = collect($permission)->first(fn ($p) => $user->can($p));
                if ($permission === null) {
                    continue;
                }
            }

            $group = isset($groups[$entry['group'] ?? '']) ? $entry['group'] : 'settings';
            $buckets[$group][] = [
                'key' => (string) $entry['key'],
                'label' => ['en' => (string) ($entry['label']['en'] ?? $entry['key']), 'ur' => (string) ($entry['label']['ur'] ?? $entry['label']['en'] ?? $entry['key'])],
                'href' => (string) $entry['href'],
                'icon' => (string) ($entry['icon'] ?? 'circle'),
                'permission' => $permission ?: null,
                'badge' => $entry['badge'] ?? null,
                '_order' => (int) ($entry['order'] ?? 100),
            ];
        }

        $out = [];
        uksort($buckets, fn ($a, $b) => $groups[$a]['order'] <=> $groups[$b]['order']);

        foreach ($buckets as $key => $items) {
            usort($items, fn ($a, $b) => [$a['_order'], $a['key']] <=> [$b['_order'], $b['key']]);
            $out[] = [
                'key' => $key,
                'label' => $groups[$key]['label'],
                'items' => array_map(function ($i) {
                    unset($i['_order']);

                    return $i;
                }, $items),
            ];
        }

        return array_slice($out, 0, self::MAX_GROUPS);
    }

    /**
     * Where a user lands after sign-in: the first of their roles listed in `modules.core.landing` whose page is in their menu,
     * else the dashboard when they may see it, else their first menu item.
     */
    public static function landing(?User $user): string
    {
        $fallback = (string) config('ims.home', '/dashboard');

        if ($user === null) {
            return $fallback;
        }

        $hrefs = collect(self::build($user))->flatMap(fn ($g) => array_column($g['items'], 'href'))->values();
        $map = (array) config('modules.core.landing', []);

        foreach ($user->getRoleNames() as $role) {
            if (isset($map[$role]) && $hrefs->contains($map[$role])) {
                return (string) $map[$role];
            }
        }

        if ($hrefs->contains($fallback) || $hrefs->isEmpty()) {
            return $fallback;
        }

        return (string) $hrefs->first();
    }
}
