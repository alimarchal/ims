<?php

namespace App\Services\Students;

use App\Enums\LookupType;
use App\Enums\StudentDocumentKind;
use App\Models\Academic\Enrollment;
use App\Models\Academic\Program;
use App\Models\Billing\Invoice;
use App\Models\Branch;
use App\Models\Lookup\BloodGroup;
use App\Models\Lookup\District;
use App\Models\Lookup\Lookup;
use App\Models\Lookup\PhoneNetwork;
use App\Models\Lookup\Qualification;
use App\Models\Lookup\StudentStatus;
use App\Models\Student\ContactPoint;
use App\Models\Student\Guardian;
use App\Models\Student\Student;
use App\Models\Student\StudentDocument;
use App\Models\User;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\Route;

/** Arrays for the Inertia pages and the PDFs (one place decides what leaves the server). */
final class StudentPresenter
{
    /** Relations needed by the profile page / PDFs (explicit eager loading, no lazy loads). */
    public static function relations(): array
    {
        $primaryFirst = fn ($q) => $q->orderByDesc('is_primary')->orderBy('created_at');

        return [
            'status:id,code,label_en,label_ur,color', 'branch:id,name,code,address,city,phone', 'qualification:id,name,name_ur',
            'district:id,name,name_ur', 'bloodGroup:id,code', 'referralSource:id,label_en,label_ur', 'admissionType:id,label_en,label_ur',
            'computerKnowledge:id,label_en,label_ur', 'certificationRequired:id,label_en,label_ur', 'appliedPrograms:id,student_id,program_id', 'creator:id,name',
            'contactPoints' => fn ($q) => $q->orderBy('kind')->orderByDesc('is_primary')->orderBy('created_at'),
            'contactPoints.phoneNetwork:id,name',
            'studentGuardians' => $primaryFirst,
            'studentGuardians.guardian:id,name,cnic,occupation',
            'studentGuardians.guardian.contactPoints' => $primaryFirst,
            'documents' => fn ($q) => $q->orderByDesc('created_at'),
        ];
    }

    public static function label(?object $m, string $en = 'label_en', string $ur = 'label_ur'): ?array
    {
        return $m === null ? null : ['id' => $m->id, 'en' => (string) $m->{$en}, 'ur' => (string) ($m->{$ur} ?: $m->{$en})];
    }

    public static function contact(ContactPoint $c): array
    {
        return [
            'id' => $c->id,
            'kind' => $c->kind->value,
            'value' => $c->value,
            'display' => ContactNormalizer::display($c->value),
            'phone_network_id' => $c->phone_network_id,
            'network' => $c->relationLoaded('phoneNetwork') ? $c->phoneNetwork?->name : null,
            'label' => $c->label,
            'is_primary' => $c->is_primary,
            'sms_opt_in' => $c->sms_opt_in,
            'whatsapp_opt_in' => $c->whatsapp_opt_in,
            'email_opt_in' => $c->email_opt_in,
            'is_active' => $c->is_active,
        ];
    }

    public static function documentUrl(Student $s, StudentDocument $d): string
    {
        return route('students.documents.show', ['student' => $s->id, 'document' => $d->id]);
    }

    /** Full profile (Inertia show + edit + PDFs). CNIC images are listed only for holders of students.documents. */
    public static function detail(Student $s, ?User $user): array
    {
        $canDocs = $user?->can('students.documents') ?? false;
        $types = $s->documents->isEmpty() ? collect() : Lookup::query()->ofType(LookupType::DocumentType)->get(['code', 'label_en', 'label_ur'])->keyBy('code');
        $photo = $s->documents->first(fn (StudentDocument $d) => $d->kind === StudentDocumentKind::Photo->value);

        return [
            'uuid' => $s->id,
            'admission_no' => $s->admission_no,
            'first_name' => $s->first_name,
            'last_name' => $s->last_name,
            'name' => $s->full_name,
            'gender' => $s->gender->value,
            'dob' => $s->dob?->toDateString(),
            'age' => $s->dob ? (int) $s->dob->diffInYears(now()) : null,
            'cnic' => $s->cnic,
            'cnic_formatted' => $s->cnic_formatted,
            'address' => $s->address,
            'admitted_on' => $s->admitted_on->toDateString(),
            'archived_at' => $s->deleted_at?->toIso8601String(),
            'created_at' => $s->created_at?->toIso8601String(),
            'created_by' => $s->creator?->name,
            'status' => $s->status ? ['id' => $s->status->id, 'code' => $s->status->code, 'en' => $s->status->label_en, 'ur' => $s->status->label_ur ?: $s->status->label_en] : null,
            'branch' => $s->branch ? ['id' => $s->branch->id, 'name' => $s->branch->name, 'code' => $s->branch->code] : null,
            'qualification' => self::label($s->qualification, 'name', 'name_ur'),
            'district' => self::label($s->district, 'name', 'name_ur'),
            'blood_group' => $s->bloodGroup ? ['id' => $s->bloodGroup->id, 'en' => $s->bloodGroup->code, 'ur' => $s->bloodGroup->code] : null,
            'referral_source' => self::label($s->referralSource),
            'admission_type' => self::label($s->admissionType),
            'computer_knowledge' => self::label($s->computerKnowledge),
            'certification_required' => self::label($s->certificationRequired),
            'applied_program_ids' => $s->appliedPrograms->pluck('program_id')->values()->all(),
            'photo_url' => $photo ? self::documentUrl($s, $photo) : null,
            'contacts' => $s->contactPoints->map(fn (ContactPoint $c) => self::contact($c))->values()->all(),
            'guardians' => $s->studentGuardians->filter(fn ($sg) => $sg->guardian !== null)->map(fn ($sg) => [
                'guardian_id' => $sg->guardian_id,
                'name' => $sg->guardian->name,
                'cnic' => $sg->guardian->cnic,
                'occupation' => $sg->guardian->occupation,
                'relationship' => $sg->relationship->value,
                'is_primary' => $sg->is_primary,
                'is_emergency' => $sg->is_emergency,
                'contacts' => $sg->guardian->contactPoints->map(fn (ContactPoint $c) => self::contact($c))->values()->all(),
            ])->values()->all(),
            'documents' => $s->documents
                ->filter(fn (StudentDocument $d) => $canDocs || $d->kind === StudentDocumentKind::Photo->value)
                ->map(fn (StudentDocument $d) => [
                    'id' => $d->id, 'kind' => $d->kind, 'label' => ['en' => $types->get($d->kind)?->label_en ?? $d->kind, 'ur' => $types->get($d->kind)?->label_ur ?: ($types->get($d->kind)?->label_en ?? $d->kind)],
                    'mime' => $d->mime, 'size' => $d->size_bytes,
                    'created_at' => $d->created_at?->toIso8601String(), 'url' => self::documentUrl($s, $d),
                ])->values()->all(),
        ];
    }

    /** Read-only enrolment + fee summary pulled from the billing models (all branches of the institute: a transferred student keeps history). */
    public static function enrolments(Student $s): array
    {
        $enrolments = Enrollment::allBranches()->where('student_id', $s->id)
            ->with(['program:id,code,name', 'pacePlan:id,code,name', 'branch:id,code,name', 'teacher:id,name'])
            ->withCount('items')
            ->orderByDesc('enrolled_on')->limit(50)->get();

        $totals = Invoice::allBranches()->where('student_id', $s->id)->where('status', '<>', 'void')
            ->selectRaw("coalesce(sum(case when status <> 'scheduled' then total end), 0) as billed")
            ->selectRaw('coalesce(sum(paid_amount), 0) as paid')
            ->selectRaw("coalesce(sum(case when status in ('issued','partial') then balance end), 0) as due")
            ->selectRaw("coalesce(sum(case when status in ('issued','partial') and due_date < current_date then balance end), 0) as overdue")
            ->selectRaw("coalesce(sum(case when status = 'scheduled' then total end), 0) as scheduled")
            ->toBase()->first();

        $show = Route::has('enrollments.show');

        return [
            'items' => $enrolments->map(fn (Enrollment $e) => [
                'id' => $e->id,
                'program' => $e->program ? ['code' => $e->program->code, 'name' => $e->program->name] : null,
                'pace' => $e->pacePlan?->name,
                'branch' => $e->branch?->code,
                'teacher' => $e->teacher?->name,
                'enrolled_on' => $e->enrolled_on->toDateString(),
                'joining_date' => $e->joining_date->toDateString(),
                'status' => $e->status->value,
                'courses' => (int) $e->items_count,
                'href' => $show ? route('enrollments.show', $e->id) : null,
            ])->all(),
            'totals' => [
                'billed' => (string) ($totals->billed ?? '0'),
                'paid' => (string) ($totals->paid ?? '0'),
                'due' => (string) ($totals->due ?? '0'),
                'overdue' => (string) ($totals->overdue ?? '0'),
                'scheduled' => (string) ($totals->scheduled ?? '0'),
            ],
            'statement_href' => Route::has('students.statement') ? route('students.statement', $s->id) : (Route::has('invoices.index') ? route('invoices.index').'?filter[student]='.$s->id : null),
        ];
    }

    /** Lookup lists for forms and filters. */
    public static function options(bool $withPrograms = false, array $keepProgramIds = [], array $keepIds = []): array
    {
        $tenant = app(CurrentTenant::class);
        $accessible = $tenant->accessibleBranchIds();
        // $keepIds = values a record already has: a switched-off one must still show (and save) on its edit form
        $offered = fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepIds);
        $lookups = Lookup::query()->where($offered)->ordered()->get(['id', 'type', 'code', 'label_en', 'label_ur', 'is_required'])->groupBy(fn ($l) => $l->type->value ?? $l->type);
        $map = fn ($rows) => collect($rows)->map(fn ($l) => ['value' => $l->id, 'en' => $l->label_en, 'ur' => $l->label_ur ?: $l->label_en, 'code' => $l->code])->values()->all();

        return [
            'statuses' => StudentStatus::query()->active()->ordered()->get(['id', 'code', 'label_en', 'label_ur'])
                ->map(fn ($s) => ['value' => $s->id, 'code' => $s->code, 'en' => $s->label_en, 'ur' => $s->label_ur ?: $s->label_en])->all(),
            'districts' => District::query()->where($offered)->ordered()->get(['id', 'name', 'name_ur'])
                ->map(fn ($d) => ['value' => $d->id, 'en' => $d->name, 'ur' => $d->name_ur ?: $d->name])->all(),
            'qualifications' => Qualification::query()->where($offered)->ordered()->get(['id', 'name', 'name_ur'])
                ->map(fn ($d) => ['value' => $d->id, 'en' => $d->name, 'ur' => $d->name_ur ?: $d->name])->all(),
            'blood_groups' => BloodGroup::query()->where($offered)->ordered()->get(['id', 'code'])->map(fn ($b) => ['value' => $b->id, 'en' => $b->code, 'ur' => $b->code])->all(),
            'networks' => PhoneNetwork::query()->where($offered)->ordered()->get(['id', 'code', 'name', 'name_ur'])->map(fn ($n) => ['value' => $n->id, 'code' => $n->code, 'en' => $n->name, 'ur' => $n->name_ur ?: $n->name])->all(),
            'referral_sources' => $map($lookups->get('referral_source', [])),
            'admission_types' => $map($lookups->get('admission_type', [])),
            'computer_knowledge' => $map($lookups->get('computer_knowledge', [])),
            'certification_required' => $map($lookups->get('certification_required', [])),
            'document_types' => collect($lookups->get('document_type', []))->map(fn ($l) => ['value' => $l->code, 'en' => $l->label_en, 'ur' => $l->label_ur ?: $l->label_en, 'required' => $l->is_required])->values()->all(),
            'branches' => $tenant->withoutTenancy(fn () => Branch::query()->whereIn('id', $accessible)->orderByDesc('is_main')->orderBy('name')->get(['id', 'name', 'code']))
                ->map(fn ($b) => ['value' => $b->id, 'en' => $b->name, 'ur' => $b->name, 'code' => $b->code])->all(),
            'programs' => $withPrograms ? Program::query()
                ->where(fn ($q) => $q->where('is_active', true)->orWhereIn('id', $keepProgramIds))->orderBy('name')->get(['id', 'code', 'name'])
                ->map(fn ($p) => ['value' => $p->id, 'en' => $p->name, 'ur' => $p->name, 'code' => $p->code])->all() : [],
        ];
    }

    /** Form list values the student (and the contacts) use now, for options(). @return list<string> */
    public static function usedValues(Student $s): array
    {
        $networks = $s->contactPoints->concat($s->studentGuardians->flatMap(fn ($g) => $g->guardian?->contactPoints ?? []))->pluck('phone_network_id');

        return $networks->merge($s->only(['district_id', 'qualification_id', 'blood_group_id', 'referral_source_id', 'admission_type_id', 'computer_knowledge_id', 'certification_required_id']))
            ->filter()->unique()->values()->all();
    }

    /** Small guardian lookup for "same family" reuse (siblings). */
    public static function guardianSummary(Guardian $g): array
    {
        return ['guardian_id' => $g->id, 'name' => $g->name, 'cnic' => $g->cnic, 'occupation' => $g->occupation];
    }
}
