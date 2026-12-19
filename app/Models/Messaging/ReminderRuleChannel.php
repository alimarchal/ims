<?php

namespace App\Models\Messaging;

use App\Enums\MessageChannel;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Channel of a reminder rule.
 *
 * Table `reminder_rule_channels`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class ReminderRuleChannel extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'reminder_rule_channels';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'reminder_rule_id',
        'channel',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
        ];
    }

    public function rule(): BelongsTo
    {
        return $this->belongsTo(ReminderRule::class, 'reminder_rule_id');
    }
}
