<?php

namespace App\Models\Messaging;

use App\Enums\ReminderEvent;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * When to send what (event + offset days + template key); channels in channels().
 *
 * Table `reminder_rules`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class ReminderRule extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'reminder_rules';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'branch_id',
        'event',
        'offset_days',
        'template_key',
        'send_time',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'event' => ReminderEvent::class,
            'offset_days' => 'integer',
            'is_active' => 'boolean',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function channels(): HasMany
    {
        return $this->hasMany(ReminderRuleChannel::class);
    }
}
