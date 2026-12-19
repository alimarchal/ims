<?php

namespace App\Services\Students;

use App\Models\Student\ContactPoint;
use App\Models\Student\Student;
use App\Support\Tenancy\CurrentTenant;

/**
 * "Is this person already admitted?" Looks across ALL branches of the institute (a student may have been admitted elsewhere):
 * same CNIC (hard duplicate: the database refuses it) or one of the student's own mobile numbers (soft: siblings share phones).
 * Returns minimal fields only (name, admission no, branch), never CNIC/phone back.
 */
final class DuplicateFinder
{
    /**
     * @param  list<string>  $phones  canonical E.164 values
     * @return list<array{uuid:string,name:string,admission_no:string,branch:string|null,match:string,openable:bool,status:?string,returning:bool}>
     */
    public function find(?string $cnic, array $phones, ?string $exceptId = null): array
    {
        $tenant = app(CurrentTenant::class);
        $current = $tenant->branchId();
        $accessible = $tenant->accessibleBranchIds();
        $found = [];

        $base = fn () => Student::allBranches()->with(['branch:id,name,code', 'status:id,code,label_en,label_ur'])
            ->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->limit(5);

        if ($cnic !== null && $cnic !== '') {
            foreach ($base()->where('cnic', $cnic)->get() as $s) {
                $found[$s->id] = $this->row($s, 'cnic', $current, $accessible);
            }
        }

        $phones = array_values(array_unique(array_filter($phones)));

        if ($phones !== []) {
            $ids = ContactPoint::query()->whereNotNull('student_id')->whereIn('value', $phones)->limit(20)->pluck('student_id')->all();

            if ($ids !== []) {
                foreach ($base()->whereIn('id', $ids)->get() as $s) {
                    $found[$s->id] ??= $this->row($s, 'phone', $current, $accessible);
                }
            }
        }

        return array_values($found);
    }

    private function row(Student $s, string $match, ?string $current, array $accessible): array
    {
        $openable = $current === null ? in_array($s->branch_id, $accessible, true) : $s->branch_id === $current;

        return [
            'uuid' => $s->id,
            'name' => $s->full_name,
            'admission_no' => $s->admission_no,
            'branch' => $s->branch?->name,
            'match' => $match,
            'openable' => $openable,
            // student lifecycle: a person who completed, left or dropped earlier comes back as the SAME record (re-admission)
            'status' => $s->status?->code,
            'returning' => in_array($s->status?->code, ['completed', 'dropped', 'inactive', 'frozen', 'transferred'], true),
        ];
    }
}
