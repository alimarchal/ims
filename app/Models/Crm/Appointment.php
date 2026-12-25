<?php

namespace App\Models\Crm;

use App\Models\Academic\Room;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Scopes\BranchScope;
use App\Models\Student\Student;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/** Counselling / visit / demo class / fee follow-up slot of a branch (table `appointments`). */
class Appointment extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids;

    public const KINDS = ['counselling', 'visit', 'demo_class', 'fee_followup'];

    public const STATUSES = ['scheduled', 'done', 'no_show', 'cancelled'];

    protected $table = 'appointments';

    protected $fillable = ['kind', 'contact_name', 'contact_phone', 'starts_at', 'duration_minutes', 'room_id', 'notes', 'remind_before_minutes'];

    protected function casts(): array
    {
        return ['starts_at' => 'immutable_datetime', 'duration_minutes' => 'integer', 'remind_before_minutes' => 'integer', 'reminder_sent_at' => 'immutable_datetime', 'staff_notified_at' => 'immutable_datetime'];
    }

    public function endsAt(): CarbonImmutable
    {
        return $this->starts_at->addMinutes($this->duration_minutes);
    }

    public function lead(): BelongsTo
    {
        return $this->belongsTo(Lead::class);
    }

    public function student(): BelongsTo
    {
        return $this->belongsTo(Student::class)->withoutGlobalScope(BranchScope::class)->withTrashed(); // the student may have moved to another branch since
    }

    public function staff(): BelongsTo
    {
        return $this->belongsTo(User::class, 'staff_id');
    }

    public function room(): BelongsTo
    {
        return $this->belongsTo(Room::class);
    }
}
