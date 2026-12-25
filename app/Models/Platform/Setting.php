<?php

namespace App\Models\Platform;

use App\Models\Concerns\BelongsToCompany;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Key/value settings: company default (branch_id NULL) overridden per branch. Value is jsonb.
 *
 *     Setting::lookup('calendar.weekly_off_days', [0]);               // current company + current branch
 *     Setting::lookup('locale.currency', 'PKR', $companyId, $branchId); // explicit scope (jobs)
 *     Setting::put('calendar.weekly_off_days', [0, 5]);                 // company-wide
 *     Setting::put('calendar.weekly_off_days', [5], branchId: $id);     // one branch
 */
class Setting extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'settings';

    protected $guarded = ['id', 'company_id'];

    protected $casts = ['value' => 'json'];

    /** @var array<string, array<string, mixed>> request memo: "company|branch" => key => value */
    private static array $memo = [];

    public static function lookup(string $key, mixed $default = null, ?string $companyId = null, ?string $branchId = null): mixed
    {
        $tenant = app(CurrentTenant::class);
        $companyId ??= $tenant->companyId();

        if ($companyId === null) {
            return $default;
        }

        $branchId ??= $tenant->branchId();
        $all = self::allFor($companyId, $branchId);

        return array_key_exists($key, $all) ? $all[$key] : $default;
    }

    /** Effective settings (branch overrides company) for one scope. @return array<string, mixed> */
    public static function allFor(string $companyId, ?string $branchId = null): array
    {
        $memoKey = $companyId.'|'.($branchId ?? '');

        if (isset(self::$memo[$memoKey])) {
            return self::$memo[$memoKey];
        }

        $rows = DB::table('settings')->forCompany($companyId)
            ->where(fn ($q) => $q->whereNull('branch_id')->when($branchId, fn ($q) => $q->orWhere('branch_id', $branchId)))
            ->orderByRaw('branch_id IS NOT NULL') // company rows first, branch rows overwrite
            ->get(['key', 'value']);

        $out = [];
        foreach ($rows as $row) {
            $out[$row->key] = json_decode($row->value, true);
        }

        return self::$memo[$memoKey] = $out;
    }

    public static function put(string $key, mixed $value, ?string $group = null, ?string $branchId = null, ?string $companyId = null): void
    {
        $companyId ??= app(CurrentTenant::class)->companyId() ?? throw new \LogicException('No company in context for Setting::put().');
        $group ??= Str::before($key, '.') ?: 'general';
        $json = json_encode($value, JSON_UNESCAPED_UNICODE);

        $conflict = $branchId === null ? '(company_id, key) WHERE branch_id IS NULL' : '(company_id, branch_id, key) WHERE branch_id IS NOT NULL';
        $upsert = Sql::pick(
            "ON CONFLICT {$conflict} DO UPDATE SET value = EXCLUDED.value, \"group\" = EXCLUDED.\"group\", updated_at = now()",
            'ON DUPLICATE KEY UPDATE value = VALUES(value), "group" = VALUES("group"), updated_at = now()',
        );

        DB::statement(
            "INSERT INTO settings (id, company_id, branch_id, \"group\", \"key\", value, created_at, updated_at)
             VALUES (?, ?, ?, ?, ?, ?, now(), now()) {$upsert}",
            [(string) Str::uuid7(), $companyId, $branchId, $group, $key, $json],
        );

        self::flush();
    }

    public static function forget(string $key, ?string $branchId = null, ?string $companyId = null): void
    {
        $companyId ??= app(CurrentTenant::class)->companyId();
        DB::table('settings')->forCompany($companyId)->where('key', $key)
            ->when($branchId, fn ($q) => $q->where('branch_id', $branchId), fn ($q) => $q->whereNull('branch_id'))->delete();
        self::flush();
    }

    public static function flush(): void
    {
        self::$memo = [];
    }
}
