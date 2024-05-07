<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class NoteRegister extends Model
{
    use HasFactory;

    protected $fillable = [
        'user_id',
        'branch_id',
        'title',
        'description',
        'priority',
        'status',
        'user_id_assigned_to',
        'due_date',
        'attachment_path',
    ];


    public function branch(): BelongsTo
    {
        return $this->belongsTo(Branch::class);
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class,'user_id_assigned_to','id');
    }

    public function notes(): HasMany
    {
        return $this->hasMany(Note::class,'note_register_id','id');
    }
}
