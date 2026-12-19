<?php

namespace App\Models\Online;

use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Crm\Appointment;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** An appointment booked on the public page. The CRM `appointments` row is the source of truth for time and status. */
class OnlineBooking extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public const PURPOSES = ['counselling', 'demo_class', 'admission', 'test'];

    /** purpose -> appointments.kind */
    public const KIND = ['counselling' => 'counselling', 'demo_class' => 'demo_class', 'admission' => 'visit', 'test' => 'visit'];

    protected $table = 'online_bookings';

    protected function casts(): array
    {
        return ['whatsapp_opt_in' => 'boolean', 'utm' => 'array', 'cancelled_at' => 'immutable_datetime', 'created_at' => 'immutable_datetime', 'reschedules' => 'integer'];
    }

    public function appointment(): BelongsTo
    {
        return $this->belongsTo(Appointment::class);
    }

    public function link(): BelongsTo
    {
        return $this->belongsTo(OnlineLink::class, 'link_id');
    }
}
