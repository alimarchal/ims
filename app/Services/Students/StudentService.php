<?php

namespace App\Services\Students;

use App\Enums\StudentDocumentKind;
use App\Enums\StudentStatusCode;
use App\Events\Students\StudentAdmitted;
use App\Events\Students\StudentTransferred;
use App\Exceptions\RuleViolation;
use App\Models\Academic\Enrollment;
use App\Models\Branch;
use App\Models\Lookup\StudentStatus;
use App\Models\Student\ContactPoint;
use App\Models\Student\Guardian;
use App\Models\Student\Student;
use App\Models\Student\StudentGuardian;
use App\Models\Student\StudentStatusHistory;
use App\Models\Student\StudentTransfer;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\NumberSequenceService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\QueryException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;

/**
 * All writes of the students module. Every operation is one transaction; domain events fire after commit.
 * Uniqueness (CNIC per company, contact value per owner, one primary per kind/guardian) is enforced by the database too;
 * the friendly checks here turn would-be constraint errors into RuleViolation modals.
 */
final class StudentService
{
    public function __construct(
        private readonly CurrentTenant $tenant,
        private readonly AuditLogger $audit,
        private readonly DuplicateFinder $duplicates,
    ) {}

    /**
     * Admit a student: person + contacts + guardians + photo/CNIC images, admission number, status history.
     *
     * @param  array<string, mixed>  $data  validated AdmitStudentRequest data
     * @param  array<string, mixed>  $files  photo, cnic_front, cnic_back (uploads) and documents: list of {kind, file}
     */
    public function admit(array $data, array $files, User $user): Student
    {
        $branchId = $this->homeBranch($data['branch_id'] ?? null);
        $cnic = ContactNormalizer::cnic($data['cnic'] ?? null);
        $contacts = $this->normalizeContacts($data['contacts'] ?? []);
        $this->assertNoDuplicates($cnic, $contacts, null, (bool) ($data['confirm_duplicates'] ?? false));

        $student = DB::transaction(function () use ($data, $files, $user, $branchId, $cnic, $contacts) {
            $branch = Branch::query()->whereKey($branchId)->firstOrFail();
            $status = $this->status(StudentStatusCode::Active->value);

            $student = new Student($this->personAttributes($data) + ['cnic' => $cnic]);
            $student->branch_id = $branchId;
            $student->status_id = $status->id;
            $student->created_by = $user->id;
            $student->admission_no = app(NumberSequenceService::class)->next('admission', $branch);
            $this->assertNoDuplicates($cnic, $contacts, null, (bool) ($data['confirm_duplicates'] ?? false)); // again: the number may have waited for the same form
            $this->saveGuarded(fn () => $student->save());

            $this->history($student, $status->id, __('Admitted'), $user);
            $this->writeContacts($student, $contacts);
            $this->writeGuardians($student, $data['guardians'] ?? []);
            $this->writeAppliedPrograms($student, $data['applied_program_ids'] ?? []);

            foreach (['photo' => StudentDocumentKind::Photo, 'cnic_front' => StudentDocumentKind::CnicFront, 'cnic_back' => StudentDocumentKind::CnicBack] as $key => $kind) {
                if (($files[$key] ?? null) instanceof UploadedFile) {
                    StudentFiles::store($student, $kind, $files[$key], $user->id);
                }
            }
            foreach ($files['documents'] ?? [] as $extra) {
                StudentFiles::store($student, (string) $extra['kind'], $extra['file'], $user->id);
            }

            $this->audit->log('student.admitted', $student, ['admission_no' => $student->admission_no]);
            event(new StudentAdmitted($student->id, $student->company_id, $student->branch_id));

            return $student;
        }, $files === [] ? 3 : 1); // stored files cannot be taken back

        return $student;
    }

    /**
     * The edit wizard: person fields plus, only when given, the contact and guardian lists - all or nothing.
     *
     * @param  array<string, mixed>  $data
     * @param  list<array<string, mixed>>|null  $contacts
     * @param  list<array<string, mixed>>|null  $guardians
     */
    public function updateProfile(Student $student, array $data, ?array $contacts, ?array $guardians, User $user): void
    {
        DB::transaction(function () use ($student, $data, $contacts, $guardians, $user) {
            $this->update($student, $data, $user);

            if ($contacts !== null) {
                $this->syncContacts($student, $contacts, (bool) ($data['confirm_duplicates'] ?? false));
            }

            if ($guardians !== null) {
                $this->syncGuardians($student, $guardians);
            }
        });
    }

    /** Person + legacy fields (not contacts / guardians / status / branch). */
    public function update(Student $student, array $data, User $user): void
    {
        $cnic = ContactNormalizer::cnic($data['cnic'] ?? null);

        if ($cnic !== null && $cnic !== $student->cnic) {
            $this->assertNoDuplicates($cnic, [], $student->id, true);
        }

        DB::transaction(function () use ($student, $data, $cnic) {
            $before = $student->getAttributes();
            $student->fill($this->personAttributes($data));
            $student->cnic = $cnic;
            $dirty = array_keys($student->getDirty());
            $this->saveGuarded(fn () => $student->save());
            if (array_key_exists('applied_program_ids', $data) && $this->writeAppliedPrograms($student, (array) $data['applied_program_ids'])) {
                $dirty[] = 'applied_program_ids';
            }

            if ($dirty !== []) {
                $this->audit->log('student.updated', $student, ['fields' => $dirty, 'old' => array_intersect_key($before, array_flip($dirty)),
                    'new' => array_intersect_key($student->getAttributes(), array_flip($dirty))]);
            }
        });
    }

    /** Replace the student's contact list (rows matched by value; removed numbers are deleted). */
    public function syncContacts(Student $student, array $contacts, bool $confirmDuplicates): void
    {
        $contacts = $this->normalizeContacts($contacts);
        $existing = $student->contactPoints()->pluck('value')->all();
        $new = array_values(array_filter($contacts, fn ($c) => ! in_array($c['value'], $existing, true)));
        $this->assertNoDuplicates(null, $new, $student->id, $confirmDuplicates);

        DB::transaction(function () use ($student, $contacts) {
            $this->writeContacts($student, $contacts);
            $this->audit->log('student.contacts_updated', $student, ['count' => count($contacts)]);
        });
    }

    public function syncGuardians(Student $student, array $guardians): void
    {
        DB::transaction(function () use ($student, $guardians) {
            $this->writeGuardians($student, $guardians);
            $this->audit->log('student.guardians_updated', $student, ['count' => count($guardians)]);
        });
    }

    public function changeStatus(Student $student, string $statusId, string $reason, User $user): void
    {
        if ($statusId === $student->status_id) {
            throw new RuleViolation('status_unchanged', __('The student already has this status.'));
        }

        $status = StudentStatus::query()->whereKey($statusId)->where('is_active', true)->firstOrFail();

        DB::transaction(function () use ($student, $status, $reason, $user) {
            $old = $student->status_id;
            $student->status_id = $status->id;
            $student->save();
            $this->history($student, $status->id, $reason, $user);
            $this->audit->log('student.status_changed', $student, ['old' => $old, 'new' => $status->code, 'reason' => $reason]);
        });
    }

    /** Move the home branch. Records student_transfers (approved by the actor) and fires StudentTransferred inside the same transaction (enrolments move atomically). */
    public function transfer(Student $student, string $toBranchId, string $effectiveOn, string $reason, User $user): StudentTransfer
    {
        $from = (string) $student->branch_id;

        if ($toBranchId === $from) {
            throw new RuleViolation('transfer_same_branch', __('The student already belongs to this branch.'));
        }

        $to = $this->tenant->withoutTenancy(fn () => Branch::query()->where('company_id', $student->company_id)->whereKey($toBranchId)
            ->where('is_active', true)->first());
        $to ?? throw new RuleViolation('transfer_branch_invalid', __('Choose an active branch of this institute.'));

        if ($effectiveOn < $student->admitted_on->toDateString()) {
            throw new RuleViolation('transfer_before_admission', __('The transfer date cannot be before the admission date.'));
        }

        return DB::transaction(function () use ($student, $from, $to, $effectiveOn, $reason, $user) {
            $locked = Student::allBranches()->whereKey($student->id)->lockForUpdate()->firstOrFail();

            if ((string) $locked->branch_id !== $from) {
                throw new RuleViolation('transfer_conflict', __('This student was moved by someone else. Reload the page.'));
            }

            $transfer = new StudentTransfer([
                'student_id' => $student->id,
                'from_branch_id' => $from,
                'to_branch_id' => $to->id,
                'effective_on' => $effectiveOn,
                'reason' => $reason,
            ]);
            $transfer->requested_by = $user->id;
            $transfer->approved_by = $user->id;
            $transfer->approved_at = now();
            $transfer->save();

            $locked->branch_id = $to->id;
            $locked->save();
            $student->branch_id = $to->id;

            $this->audit->log('student.transferred', $locked, ['from' => $from, 'to' => $to->id, 'effective_on' => $effectiveOn, 'reason' => $reason]);
            event(new StudentTransferred($student->id, $from, $to->id, $student->company_id, $to->id));

            return $transfer;
        }, 3);
    }

    /** Archive (soft delete). Refused while the student still owes money. */
    public function archive(Student $student, string $reason): void
    {
        $dues = (float) DB::table('invoices')->forCompany()->where('student_id', $student->id)
            ->whereIn('status', ['issued', 'partial'])->sum('balance');

        if ($dues > 0) {
            throw new RuleViolation('student_has_dues', __('This student still owes Rs :amount. Settle or void the invoices before archiving.', ['amount' => number_format($dues)]));
        }

        // an open enrolment would keep its seat and go on making invoices for a student nobody can open any more
        if (Enrollment::allBranches()->where('student_id', $student->id)->open()->exists()) {
            throw new RuleViolation('student_enrolled', __('This student still has an open enrolment. Drop or complete it before archiving, so that the seat and later fees are released.'));
        }

        DB::transaction(function () use ($student, $reason) {
            $student->delete();
            $this->audit->log('student.archived', $student, ['reason' => $reason]);
        });
    }

    public function restore(Student $student): void
    {
        if ($student->cnic !== null && Student::allBranches()->where('cnic', $student->cnic)->whereKeyNot($student->id)->exists()) {
            throw new RuleViolation('duplicate_cnic', __('Another student with the same CNIC exists. Archive or correct that record first.'));
        }

        DB::transaction(function () use ($student) {
            $student->restore();
            $this->audit->log('student.restored', $student);
        });
    }

    /* ---------------------------------------------------------------- helpers */

    /** @return array<string, mixed> */
    /** Replace the "Applied for" ticks; true when they changed. @param list<string> $ids */
    private function writeAppliedPrograms(Student $student, array $ids): bool
    {
        $ids = array_values(array_unique(array_filter(array_map('strval', $ids))));
        $have = $student->appliedPrograms()->pluck('program_id')->all();
        if (array_diff($ids, $have) === [] && array_diff($have, $ids) === []) {
            return false;
        }
        $student->appliedPrograms()->whereNotIn('program_id', $ids ?: ['00000000-0000-0000-0000-000000000000'])->delete();
        foreach (array_diff($ids, $have) as $id) {
            $student->appliedPrograms()->create(['program_id' => $id]);
        }

        return true;
    }

    private function personAttributes(array $data): array
    {
        $out = [];

        foreach ((new Student)->getFillable() as $field) {
            if ($field === 'cnic') {
                continue;
            }

            if (array_key_exists($field, $data)) {
                $value = $data[$field];
                $out[$field] = is_string($value) ? (trim($value) === '' ? null : trim($value)) : $value;
            }
        }

        return $out;
    }

    private function homeBranch(?string $requested): string
    {
        $current = $this->tenant->branchId();

        if ($current !== null) {
            return $current;
        }

        if ($requested === null || ! in_array($requested, $this->tenant->accessibleBranchIds(), true)) {
            throw new RuleViolation('branch_required', __('Choose the branch the student is admitted to.'));
        }

        return $requested;
    }

    private function status(string $code): StudentStatus
    {
        return StudentStatus::query()->where('code', $code)->first()
            ?? throw new RuleViolation('status_missing', __('Student statuses are not set up for this institute.'));
    }

    private function history(Student $student, string $statusId, ?string $reason, User $user): void
    {
        $row = new StudentStatusHistory(['student_id' => $student->id, 'status_id' => $statusId, 'changed_at' => now(), 'reason' => $reason]);
        $row->changed_by = $user->id;
        $row->save();
    }

    /**
     * Canonical values, opt-ins only where the channel exists, duplicates (same value) dropped, exactly one primary per kind.
     *
     * @return list<array<string, mixed>>
     */
    public function normalizeContacts(array $contacts): array
    {
        $out = [];
        $seen = [];
        $primary = [];

        foreach ($contacts as $c) {
            $kind = (string) ($c['kind'] ?? 'mobile');
            $value = ContactNormalizer::value($kind, (string) ($c['value'] ?? ''));

            if ($value === '' || isset($seen[$value])) {
                continue;
            }

            $seen[$value] = true;
            $mobile = $kind === 'mobile';
            $isPrimary = (bool) ($c['is_primary'] ?? false) && ! isset($primary[$kind]);

            if ($isPrimary) {
                $primary[$kind] = true;
            }

            $out[] = [
                'kind' => $kind,
                'value' => $value,
                'phone_network_id' => $mobile ? ($c['phone_network_id'] ?? null) : null,
                'label' => isset($c['label']) && trim((string) $c['label']) !== '' ? trim((string) $c['label']) : null,
                'is_primary' => $isPrimary,
                'sms_opt_in' => $mobile && (bool) ($c['sms_opt_in'] ?? false),
                'whatsapp_opt_in' => $mobile && (bool) ($c['whatsapp_opt_in'] ?? false),
                'email_opt_in' => $kind === 'email' && (bool) ($c['email_opt_in'] ?? false),
                'is_active' => (bool) ($c['is_active'] ?? true),
            ];
        }

        foreach ($out as $i => $c) {
            if (! isset($primary[$c['kind']])) {
                $out[$i]['is_primary'] = true;
                $primary[$c['kind']] = true;
            }
        }

        return $out;
    }

    /** CNIC duplicates always refuse; phone duplicates refuse until the user confirmed them (siblings may share a number). */
    private function assertNoDuplicates(?string $cnic, array $contacts, ?string $exceptId, bool $phonesConfirmed): void
    {
        $phones = $phonesConfirmed ? [] : array_column(array_filter($contacts, fn ($c) => $c['kind'] !== 'email'), 'value');
        $matches = $this->duplicates->find($cnic, $phones, $exceptId);

        foreach ($matches as $m) {
            if ($m['match'] === 'cnic') {
                throw new RuleViolation('duplicate_cnic', __('A student with this CNIC is already admitted: :name (:no, :branch).',
                    ['name' => $m['name'], 'no' => $m['admission_no'], 'branch' => (string) $m['branch']]), ['matches' => $matches]);
            }
        }

        if ($matches !== []) {
            throw new RuleViolation('duplicate_phone', __('This mobile number already belongs to :name (:no). Open that student, or confirm that this is a different person.',
                ['name' => $matches[0]['name'], 'no' => $matches[0]['admission_no']]), ['matches' => $matches]);
        }
    }

    /** Owner-agnostic contact write: replace by value, clear primaries first (partial unique index). */
    private function syncOwnerContacts(Student|Guardian $owner, array $contacts): void
    {
        $column = $owner instanceof Student ? 'student_id' : 'guardian_id';
        $values = array_column($contacts, 'value');
        $owner->contactPoints()->when($values !== [], fn ($q) => $q->whereNotIn('value', $values))->delete();
        $owner->contactPoints()->where('is_primary', true)->update(['is_primary' => false]);
        $existing = $owner->contactPoints()->get()->keyBy('value');

        foreach ($contacts as $c) {
            $row = $existing[$c['value']] ?? new ContactPoint;
            $row->fill($c);
            $row->{$column} = $owner->id;
            $row->save();
        }
    }

    private function writeContacts(Student $student, array $contacts): void
    {
        $this->syncOwnerContacts($student, $contacts);
    }

    /** Guardians are shared between siblings: an existing guardian is reused by id (already linked) or by CNIC. */
    private function writeGuardians(Student $student, array $guardians): void
    {
        $linked = StudentGuardian::query()->where('student_id', $student->id)->pluck('guardian_id')->all();
        $keep = [];
        $hasPrimary = false;
        StudentGuardian::query()->where('student_id', $student->id)->update(['is_primary' => false]);

        foreach (array_values($guardians) as $i => $g) {
            $cnic = ContactNormalizer::cnic($g['cnic'] ?? null);
            $guardian = null;

            if ($cnic !== null) {
                $guardian = Guardian::query()->where('cnic', $cnic)->first();
            }

            if ($guardian === null && ! empty($g['guardian_id']) && in_array($g['guardian_id'], $linked, true)) {
                $guardian = Guardian::query()->find($g['guardian_id']);
            }

            $guardian ??= new Guardian;
            $guardian->fill(['name' => trim((string) $g['name']), 'occupation' => $this->blank($g['occupation'] ?? null)]);

            if ($cnic !== null) {
                $guardian->cnic = $cnic;
            }

            $guardian->save();

            if (in_array($guardian->id, $keep, true)) {
                continue; // the same person entered twice
            }

            $keep[] = $guardian->id;
            $isPrimary = ! $hasPrimary && (bool) ($g['is_primary'] ?? false);
            $hasPrimary = $hasPrimary || $isPrimary;
            $isEmergency = (bool) ($g['is_emergency'] ?? false);

            $pivot = StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $guardian->id)->first() ?? new StudentGuardian;
            $pivot->fill(['student_id' => $student->id, 'guardian_id' => $guardian->id, 'relationship' => $g['relationship'], 'is_primary' => $isPrimary, 'is_emergency' => $isEmergency]);
            $pivot->save();

            if (array_key_exists('contacts', $g)) {
                $this->syncOwnerContacts($guardian, $this->normalizeContacts($g['contacts'] ?? []));
            }
        }

        // removed links; a guardian left without any student is deleted (cascades its contacts)
        $removed = array_values(array_diff($linked, $keep));

        if ($removed !== []) {
            StudentGuardian::query()->where('student_id', $student->id)->whereIn('guardian_id', $removed)->delete();
            Guardian::query()->whereIn('id', $removed)->whereNotExists(fn ($q) => $q->selectRaw('1')->from('student_guardians as sg')
                ->whereColumn('sg.guardian_id', 'guardians.id'))->delete();
        }

        if ($keep !== [] && ! $hasPrimary) {
            StudentGuardian::query()->where('student_id', $student->id)->where('guardian_id', $keep[0])->update(['is_primary' => true]);
        }
    }

    private function blank(mixed $v): ?string
    {
        return is_string($v) && trim($v) !== '' ? trim($v) : null;
    }

    /** Unique-violation safety net (race between the check and the insert). */
    private function saveGuarded(callable $save): void
    {
        try {
            $save();
        } catch (QueryException $e) {
            if (str_contains($e->getMessage(), 'students_cnic_uq')) {
                throw new RuleViolation('duplicate_cnic', __('A student with this CNIC is already admitted.'));
            }

            throw $e;
        }
    }
}
