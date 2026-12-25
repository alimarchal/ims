<?php

namespace App\Models\Crm;

use App\Models\Academic\Program;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An inquiry (lead) travelling the pipeline new -> contacted -> appointment -> visited -> admitted | lost. Branch scoped.
 *
 * Table `leads`. uuid primary key; relations are never auto-loaded.
 */
class Lead extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids, SoftDeletes;

    public const STATUSES = ['new', 'contacted', 'appointment', 'visited', 'admitted', 'lost'];

    public const OPEN = ['new', 'contacted', 'appointment', 'visited'];

    public const SOURCES = ['walk_in', 'phone', 'whatsapp', 'facebook', 'instagram', 'website', 'referral', 'campaign', 'event', 'other'];

    protected $table = 'leads';

    protected $fillable = ['name', 'phone', 'phone2', 'email', 'source', 'preferred_time', 'notes', 'next_follow_up_on'];

    protected function casts(): array
    {
        return [
            'next_follow_up_on' => 'immutable_date',
            'consent_sms' => 'boolean',
            'consent_whatsapp' => 'boolean',
            'consent_email' => 'boolean',
            'consent_at' => 'immutable_datetime',
            'opted_out_at' => 'immutable_datetime',
            'admitted_at' => 'immutable_datetime',
        ];
    }

    public function programs(): BelongsToMany
    {
        return $this->belongsToMany(Program::class, 'lead_programs', 'lead_id', 'program_id');
    }

    public function activities(): HasMany
    {
        return $this->hasMany(LeadActivity::class);
    }

    public function assignee(): BelongsTo
    {
        return $this->belongsTo(User::class, 'assigned_to');
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function isOpen(): bool
    {
        return in_array($this->status, self::OPEN, true);
    }
}
