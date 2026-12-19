<?php

namespace App\Models\Messaging;

use App\Enums\MessageChannel;
use App\Enums\MessageStatus;
use App\Models\Branch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * Every outgoing message (queued -> sent/failed/skipped). dedupe_key makes reminder runs idempotent.
 *
 * Table `message_outbox`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class MessageOutbox extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'message_outbox';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'branch_id',
        'channel',
        'to_address',
        'template_id',
        'payload',
        'subject',
        'body',
        'scheduled_at',
        'related_type',
        'related_id',
        'dedupe_key',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'payload' => 'array',
            'status' => MessageStatus::class,
            'attempts' => 'integer',
            'scheduled_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
        ];
    }

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function template(): BelongsTo
    {
        return $this->belongsTo(MessageTemplate::class, 'template_id');
    }

    public function scopeDue(Builder $query): Builder
    {
        return $query->where('status', MessageStatus::Queued->value)->where('scheduled_at', '<=', now());
    }
}
