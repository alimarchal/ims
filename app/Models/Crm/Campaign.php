<?php

namespace App\Models\Crm;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/** A bulk message to an audience built from students, leads and imported contacts. Table `campaigns`. */
class Campaign extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public bool $branchOptional = true;

    protected $table = 'campaigns';

    protected function casts(): array
    {
        return ['audience' => 'array', 'channels' => 'array', 'scheduled_at' => 'immutable_datetime', 'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime'];
    }

    public function recipients(): HasMany
    {
        return $this->hasMany(CampaignRecipient::class);
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }
}
