<?php

namespace App\Support\Rbac;

/**
 * Single source of truth for permissions, default role grants, nav entries and numbering types: merges every
 * config/modules/<module>.php manifest (Laravel loads them as config('modules.<module>')).
 */
final class PermissionCatalog
{
    /** Global roles seeded on every install, in display order. */
    public const ROLES = [
        'owner', 'head_office_admin', 'branch_manager', 'receptionist', 'accountant', 'teacher', 'certificate_officer', 'viewer', 'super_admin',
    ];

    /** Roles a tenant user may never assign (platform only). */
    public const PLATFORM_ROLES = ['super_admin'];

    public const ROLE_LABELS = [
        'owner' => ['en' => 'Owner', 'ur' => 'مالک'],
        'head_office_admin' => ['en' => 'Head office admin', 'ur' => 'ہیڈ آفس ایڈمن'],
        'branch_manager' => ['en' => 'Branch manager', 'ur' => 'برانچ مینیجر'],
        'receptionist' => ['en' => 'Receptionist', 'ur' => 'ریسپشنسٹ'],
        'accountant' => ['en' => 'Accountant', 'ur' => 'اکاؤنٹنٹ'],
        'teacher' => ['en' => 'Teacher', 'ur' => 'استاد'],
        'certificate_officer' => ['en' => 'Certificate officer', 'ur' => 'سرٹیفکیٹ آفیسر'],
        'viewer' => ['en' => 'Viewer', 'ur' => 'ناظر'],
        'super_admin' => ['en' => 'Platform super admin', 'ur' => 'پلیٹ فارم ایڈمن'],
    ];

    /** @return array<string, array<string, mixed>> module key => manifest */
    public static function modules(): array
    {
        $modules = config('modules', []);
        ksort($modules);

        return is_array($modules) ? $modules : [];
    }

    /** @return array<string, array{module:string, label:array{en:string,ur:string}}> name => meta */
    public static function permissions(): array
    {
        $out = [];

        foreach (self::modules() as $module => $manifest) {
            foreach ((array) ($manifest['permissions'] ?? []) as $key => $value) {
                $name = is_int($key) ? (string) $value : (string) $key;
                $label = is_array($value) ? $value : ['en' => $name, 'ur' => $name];
                $out[$name] = ['module' => (string) $module, 'label' => ['en' => (string) ($label['en'] ?? $name), 'ur' => (string) ($label['ur'] ?? $label['en'] ?? $name)]];
            }
        }

        ksort($out);

        return $out;
    }

    /** @return list<string> */
    public static function names(): array
    {
        return array_keys(self::permissions());
    }

    /** @return array<string, list<string>> permission names grouped by their prefix (`users`, `branches`, ...) */
    public static function grouped(): array
    {
        $groups = [];

        foreach (self::names() as $name) {
            $groups[strstr($name, '.', true) ?: $name][] = $name;
        }

        return $groups;
    }

    /** Expanded default grants for one role: union of every module's entry, '*' and 'prefix.*' expanded. @return list<string> */
    public static function grantsFor(string $role): array
    {
        $all = self::names();
        $grants = [];

        foreach (self::modules() as $manifest) {
            foreach ((array) ($manifest['roles'][$role] ?? []) as $pattern) {
                $grants = array_merge($grants, self::expand((string) $pattern, $all));
            }
        }

        $grants = array_values(array_unique($grants));
        sort($grants);

        return $grants;
    }

    /** @param list<string> $all @return list<string> */
    public static function expand(string $pattern, array $all): array
    {
        if ($pattern === '*') {
            return $all;
        }

        if (str_ends_with($pattern, '.*')) {
            $prefix = substr($pattern, 0, -1);

            return array_values(array_filter($all, fn ($n) => str_starts_with($n, $prefix)));
        }

        return in_array($pattern, $all, true) ? [$pattern] : [];
    }

    /** @return list<array<string, mixed>> */
    public static function navEntries(): array
    {
        $entries = [];

        foreach (self::modules() as $module => $manifest) {
            foreach ((array) ($manifest['nav'] ?? []) as $entry) {
                $entries[] = $entry + ['module' => $module];
            }
        }

        return $entries;
    }

    /** @return array<string, array<string, mixed>> group key => overrides from manifests */
    public static function navGroups(): array
    {
        $groups = [];

        foreach (self::modules() as $manifest) {
            foreach ((array) ($manifest['groups'] ?? []) as $key => $group) {
                $groups[$key] = array_merge($groups[$key] ?? [], (array) $group);
            }
        }

        return $groups;
    }

    /** @return array<string, array<string, mixed>> numbering type => config */
    public static function numberingTypes(): array
    {
        $types = (array) config('numbering.types', []);

        foreach (self::modules() as $manifest) {
            $types = array_merge($types, (array) ($manifest['numbering'] ?? []));
        }

        return $types;
    }
}
