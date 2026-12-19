<?php

namespace App\Models\Online;

use App\Models\Academic\Program;
use App\Models\Academic\TimeSlot;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Crm\Lead;
use App\Models\User;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** A registration sent from the public form. Always created PENDING; staff approve (student created) or reject (reason). */
class OnlineRegistration extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public const STATUSES = ['pending', 'approved', 'rejected'];

    protected $table = 'online_registrations';

    protected $fillable = ['name', 'father_name', 'gender', 'mobile', 'whatsapp_opt_in', 'cnic', 'email', 'city', 'program_id', 'slot_id', 'coupon_code'];

    protected function casts(): array
    {
        return ['whatsapp_opt_in' => 'boolean', 'utm' => 'array', 'reviewed_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function slot(): BelongsTo
    {
        return $this->belongsTo(TimeSlot::class, 'slot_id');
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(OnlineLink::class, 'link_id');
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function reviewer(): BelongsTo
    {
        return $this->belongsTo(User::class, 'reviewed_by');
    }
}
