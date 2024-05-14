<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class AuditObservation extends Model
{
    use HasFactory;
    protected $fillable = [
        'user_id',
        'student_id',
        'branch_id',
        'title',
        'description',
        'assigned_to',
        'due_date',
        'type',
        'priority',
        'status',
        'attachment',
    ];

    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }


    public function assignedTo(): BelongsTo
    {
        return $this->belongsTo(User::class,'assigned_to','id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class,'audit_observation_id','id');
    }
}
