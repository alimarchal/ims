<?php

namespace App\Models\Messaging;

use App\Enums\MessageChannel;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * Message text with {placeholders} per key x channel x locale.
 *
 * Table `message_templates`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class MessageTemplate extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'message_templates';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'key',
        'channel',
        'locale',
        'subject',
        'body',
        'is_active',
    ];

    protected function casts(): array
    {
        return [
            'channel' => MessageChannel::class,
            'is_active' => 'boolean',
        ];
    }

    public function messages(): HasMany
    {
        return $this->hasMany(MessageOutbox::class, 'template_id');
    }
}
