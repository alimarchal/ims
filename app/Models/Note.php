<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Note extends Model
{

    protected $fillable = [
        'user_id',
        'branch_id',
        'audit_observation_id',
        'student_id',
        'note_register_id',
        'remarks',
        'type',
        'priority',
        'status',
        'assigned_to',
        'due_date',
        'attachment',
    ];


    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class,'user_id');
    }
}
