<?php

namespace App\Models\Crm;

use App\Models\Concerns\BelongsToCompany;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** One uploaded CSV / XLSX and what became of it; doubles as the consent log (who confirmed, when). Table `marketing_imports`. */
class MarketingImport extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'marketing_imports';

    protected function casts(): array
    {
        return [
            'mapping' => 'array', 'options' => 'array', 'consent_confirmed_at' => 'immutable_datetime',
            'started_at' => 'immutable_datetime', 'finished_at' => 'immutable_datetime',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
