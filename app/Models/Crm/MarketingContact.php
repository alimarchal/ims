<?php

namespace App\Models\Crm;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * A person who is not a student (old students, campaign sign-ups, walk-ins ...). Reachable only through a channel whose consent flag is set
 * and while `opted_out_at` is null. branch_id NULL = the whole institute.
 *
 * Table `marketing_contacts`.
 */
class MarketingContact extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids, SoftDeletes;

    public const SOURCES = ['old_students', 'campaign', 'walk_in', 'referral', 'website', 'social', 'event', 'import', 'other'];

    public bool $branchOptional = true;

    protected $table = 'marketing_contacts';

    protected $fillable = ['name', 'phone', 'email', 'source', 'notes'];

    protected function casts(): array
    {
        return [
            'sms_consent' => 'boolean', 'whatsapp_consent' => 'boolean', 'email_consent' => 'boolean',
            'consent_at' => 'immutable_datetime', 'opted_out_at' => 'immutable_datetime',
        ];
    }

    public function tags(): HasMany
    {
        return $this->hasMany(MarketingContactTag::class, 'contact_id');
    }

    public function import(): BelongsTo
    {
        return $this->belongsTo(MarketingImport::class, 'import_id');
    }

    /** Contacts that may be written to on `$channel` (consent flag set and not opted out). */
    public function scopeConsenting(Builder $q, string $channel): Builder
    {
        return $q->whereNull('opted_out_at')->where($channel.'_consent', true);
    }
}
