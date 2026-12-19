<?php

namespace App\Models\Crm;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Model;

/** Tag of a marketing contact (table `marketing_contact_tags`, composite key contact + tag). */
class MarketingContactTag extends Model
{
    use BelongsToCompany;

    public $incrementing = false;

    public $timestamps = false;

    protected $table = 'marketing_contact_tags';

    protected $primaryKey = 'contact_id';

    protected $keyType = 'string';

    protected $fillable = ['contact_id', 'tag'];
}
