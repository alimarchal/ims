<?php

namespace App\Models\Crm;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** (person, channel) a campaign tried; the message outbox row says whether it was sent. Table `campaign_recipients`. */
class CampaignRecipient extends Model
{
    use BelongsToCompany, HasUuids;

    public const UPDATED_AT = null;

    protected $table = 'campaign_recipients';

    public function campaign(): BelongsTo
    {
        return $this->belongsTo(Campaign::class);
    }
}
