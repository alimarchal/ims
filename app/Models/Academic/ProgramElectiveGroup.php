<?php

namespace App\Models\Academic;

use App\Models\Concerns\BelongsToCompany;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * "Choose min..max of these courses" inside a programme. program_courses rows with this group are its choices; rows without a
 * group are required.
 *
 * Table `program_elective_groups`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class ProgramElectiveGroup extends Model
{
    use BelongsToCompany, HasUuids;

    protected $table = 'program_elective_groups';

    protected $fillable = ['program_id', 'name', 'name_ur', 'min_select', 'max_select', 'sort'];

    protected function casts(): array
    {
        return ['min_select' => 'integer', 'max_select' => 'integer', 'sort' => 'integer'];
    }

    public function program(): BelongsTo
    {
        return $this->belongsTo(Program::class);
    }

    public function programCourses(): HasMany
    {
        return $this->hasMany(ProgramCourse::class, 'elective_group_id')->orderBy('sequence');
    }
}
