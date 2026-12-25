<?php

namespace App\Models\Student;

use App\Enums\Gender;
use App\Models\Academic\Enrollment;
use App\Models\Billing\Invoice;
use App\Models\Billing\Payment;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Models\Lookup\BloodGroup;
use App\Models\Lookup\District;
use App\Models\Lookup\Lookup;
use App\Models\Lookup\Qualification;
use App\Models\Lookup\StudentStatus;
use App\Models\User;
use App\Support\Database\Sql;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Support\Facades\DB;

/**
 * A person admitted to the institute. Company-level record with a HOME branch (branch-scoped).
 * Contacts: contactPoints(); guardians: guardians() (pivot StudentGuardian); current status: status() (history in statusHistory()).
 *
 * Table `students`. uuid primary key (v7, app generated); relations are never auto-loaded (no $with).
 */
class Student extends Model
{
    use BelongsToBranch, BelongsToCompany, HasUuids, SoftDeletes;

    protected $table = 'students';

    /** Mass-assignable whitelist. company_id/branch_id come from the tenant traits; actor columns, caches and status are set by services. */
    protected $fillable = [
        'first_name',
        'last_name',
        'gender',
        'dob',
        'cnic',
        'qualification_id',
        'district_id',
        'address',
        'blood_group_id',
        'admitted_on',
        'referral_source_id',
        'admission_type_id',
        'computer_knowledge_id',
        'certification_required_id',
    ];

    protected function casts(): array
    {
        return [
            'gender' => Gender::class,
            'dob' => 'immutable_date',
            'admitted_on' => 'immutable_date',
            'created_at' => 'immutable_datetime',
            'updated_at' => 'immutable_datetime',
            'deleted_at' => 'immutable_datetime',
        ];
    }

    public function status(): BelongsTo
    {
        return $this->belongsTo(StudentStatus::class, 'status_id');
    }

    public function qualification(): BelongsTo
    {
        return $this->belongsTo(Qualification::class);
    }

    public function district(): BelongsTo
    {
        return $this->belongsTo(District::class);
    }

    public function bloodGroup(): BelongsTo
    {
        return $this->belongsTo(BloodGroup::class);
    }

    public function referralSource(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'referral_source_id');
    }

    public function admissionType(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'admission_type_id');
    }

    public function certificationRequired(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'certification_required_id');
    }

    /** Legacy "Applied for" ticks of the admission form (interest only; enrolments are separate). */
    public function appliedPrograms(): HasMany
    {
        return $this->hasMany(StudentAppliedProgram::class);
    }

    public function computerKnowledge(): BelongsTo
    {
        return $this->belongsTo(Lookup::class, 'computer_knowledge_id');
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(User::class, 'created_by');
    }

    public function guardians(): BelongsToMany
    {
        return $this->belongsToMany(Guardian::class, 'student_guardians')->using(StudentGuardian::class)
            ->withPivot(['id', 'company_id', 'relationship', 'is_primary', 'is_emergency'])->withTimestamps();
    }

    public function studentGuardians(): HasMany
    {
        return $this->hasMany(StudentGuardian::class);
    }

    public function contactPoints(): HasMany
    {
        return $this->hasMany(ContactPoint::class);
    }

    public function documents(): HasMany
    {
        return $this->hasMany(StudentDocument::class);
    }

    public function notes(): HasMany
    {
        return $this->hasMany(StudentNote::class);
    }

    public function statusHistory(): HasMany
    {
        return $this->hasMany(StudentStatusHistory::class);
    }

    public function transfers(): HasMany
    {
        return $this->hasMany(StudentTransfer::class);
    }

    public function enrollments(): HasMany
    {
        return $this->hasMany(Enrollment::class);
    }

    public function invoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    public function payments(): HasMany
    {
        return $this->hasMany(Payment::class);
    }

    protected function fullName(): Attribute
    {
        return Attribute::get(fn (): string => trim($this->first_name.' '.($this->last_name ?? '')));
    }

    /** Formatted CNIC 12345-1234567-1 (stored as 13 digits). */
    protected function cnicFormatted(): Attribute
    {
        return Attribute::get(fn (): ?string => $this->cnic === null ? null
            : substr($this->cnic, 0, 5).'-'.substr($this->cnic, 5, 7).'-'.substr($this->cnic, 12, 1));
    }

    /**
     * Tiered quick search (uses the indexes): mostly digits -> admission no / CNIC prefix / phone substring (0300 / 92 / +92
     * prefixes ignored); 1-2 letters -> first-name prefix; 3+ characters -> trigram substring on "first last" or admission no prefix.
     */
    public function scopeSearch(Builder $query, ?string $term): Builder
    {
        $term = trim((string) $term);

        if ($term === '') {
            return $query;
        }

        $digits = preg_replace('/\D+/', '', $term);
        $lower = mb_strtolower($term);

        if ($digits !== '' && strlen($digits) >= 4 && strlen($digits) >= mb_strlen(preg_replace('/[\s\-+]/', '', $term)) - 1) {
            return $query->where(function (Builder $q) use ($digits, $lower): void {
                $q->whereRaw('lower(admission_no) LIKE ?', [$lower.'%'])
                    ->orWhere('cnic', 'like', $digits.'%')
                    ->orWhereIn('id', ContactPoint::query()->select('student_id')->whereNotNull('student_id')
                        ->where('value', 'like', '%'.preg_replace('/^(0092|92|0)/', '', $digits).'%'));
            });
        }

        if (mb_strlen($lower) < 3) {
            return $query->whereRaw('lower(first_name) LIKE ?', [addcslashes($lower, '%_\\').'%']);
        }

        $like = addcslashes($lower, '%_\\');

        return $query->where(fn (Builder $q) => $q->whereRaw("lower(first_name || ' ' || coalesce(last_name, '')) LIKE ?", ['%'.$like.'%'])
            ->orWhereRaw('lower(admission_no) LIKE ?', [$like.'%']));
    }

    /**
     * One at a time for the money and enrolments of a student, until the transaction ends. Always the first lock taken; after it come
     * rooms, enrolment, course runs, invoices (by id), receipts, number sequences: a fixed order cannot deadlock.
     */
    public static function hold(string $id): void
    {
        DB::select('SELECT 1 FROM students WHERE id = ? '.Sql::pick('FOR NO KEY UPDATE', 'FOR UPDATE'), [$id]);
    }

    public function scopeWithStatusCode(Builder $query, string ...$codes): Builder
    {
        return $query->whereIn('status_id', StudentStatus::query()->select('id')->whereIn('code', $codes));
    }
}
