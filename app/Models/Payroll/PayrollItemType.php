<?php

namespace App\Models\Payroll;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;

/**
 * Name of an earning or deduction the institute uses (Incentive, Transport, Late arrival ...). Switched off, never deleted.
 *
 * Table `payroll_item_types`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class PayrollItemType extends Model
{
    use BelongsToCompany, HasUuids;

    /** Starting list of a new institute: direction => [English, Urdu]. */
    private const DEFAULTS = [
        'earning' => [['Incentive', 'حوصلہ افزائی'], ['Transport', 'ٹرانسپورٹ'], ['Mobile', 'موبائل'], ['Overtime', 'اوور ٹائم']],
        'deduction' => [['Penalty', 'جرمانہ'], ['Late arrival', 'دیر سے آمد'], ['Loss or damage', 'نقصان یا توڑ پھوڑ']],
    ];

    protected $table = 'payroll_item_types';

    protected $fillable = ['direction', 'name', 'name_ur', 'is_active'];

    protected function casts(): array
    {
        return ['is_active' => 'boolean'];
    }

    /** Every name of the current institute; the starting list is written the first time. @return list<array<string, mixed>> */
    public static function options(): array
    {
        if (! self::query()->exists()) {
            foreach (self::DEFAULTS as $direction => $names) {
                foreach ($names as [$en, $ur]) {
                    self::query()->firstOrCreate(['direction' => $direction, 'name' => $en], ['name_ur' => $ur, 'is_active' => true]);
                }
            }
        }

        return self::query()->orderBy('direction')->orderBy('name')->get(['id', 'direction', 'name', 'name_ur', 'is_active'])
            ->map(fn (self $t) => $t->only(['id', 'direction', 'name', 'name_ur', 'is_active']))->all();
    }
}
