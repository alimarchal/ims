<?php

namespace App\Services\Online;

use App\Exceptions\RuleViolation;
use App\Models\Crm\Lead;
use App\Models\Online\OnlineLink;
use App\Models\Online\OnlineRegistration;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Audit\AuditLogger;
use App\Services\Crm\LeadService;
use App\Services\Students\StudentFiles;
use App\Services\Students\StudentRules;
use App\Services\Students\StudentService;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

/**
 * Online registrations: receive (always PENDING, one DB transaction, idempotent on the form nonce), edit, approve (student admitted through
 * the students module, inquiry marked admitted) and reject (reason). Every step is audited; messages go out after the commit.
 */
final class RegistrationService
{
    public function __construct(
        private readonly CurrentTenant $tenant,
        private readonly LeadBridge $leads,
        private readonly LeadService $leadService,
        private readonly OnlineMessages $messages,
        private readonly AuditLogger $audit,
    ) {}

    /**
     * @param  array<string, mixed>  $d  validated + normalised public input
     * @param  array<string, string>  $utm
     * @return array{0: OnlineRegistration, 1: bool} the registration and whether it was created now (false = the same form sent again)
     */
    public function submit(OnlineLink $link, string $branchId, array $d, ?UploadedFile $photo, string $nonce, array $utm, ?string $ipHash): array
    {
        $companyId = (string) $link->company_id;
        $config = OnlineSettings::for($companyId, $branchId);
        $id = (string) Str::uuid7();
        $photoPath = null;

        if ($photo !== null && $config['fields']['photo']) {
            $photoPath = 'online/'.$companyId.'/'.$id.'.'.(strtolower($photo->guessExtension() ?: 'jpg'));
            StudentFiles::disk()->put($photoPath, (string) file_get_contents($photo->getRealPath()));
        }

        try {
            [$reg, $created] = $this->tenant->runAs($companyId, $branchId, fn () => DB::transaction(function () use ($link, $branchId, $d, $nonce, $utm, $ipHash, $config, $id, $photoPath, $companyId) {
                DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['online-reg|'.$companyId.'|'.$nonce]);

                $existing = OnlineRegistration::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('idempotency_key', $nonce)->first();
                if ($existing !== null) {
                    return [$existing, false];
                }

                $today = OnlineRegistration::query()->where('branch_id', $branchId)->where('created_at', '>=', now()->startOfDay())->count();
                if ($today >= (int) $config['daily_registrations']) {
                    throw RuleViolation::because('online_daily_limit', __('We cannot take more online registrations today. Please try again tomorrow or call us.'));
                }

                $reference = self::uniqueReference('R', 'online_registrations', $companyId);
                $programIds = ! empty($d['program_id']) ? [(string) $d['program_id']] : [];
                $slot = ! empty($d['slot_id']) ? DB::table('time_slots')->where('id', $d['slot_id'])->value('label') : null;
                $lead = $this->leads->upsert($branchId, $d['name'], $d['mobile'], $d['email'] ?? null, (bool) ($d['whatsapp_opt_in'] ?? false), $link, $programIds,
                    'Online registration '.$reference, $slot ? (string) $slot : null);

                $reg = new OnlineRegistration;
                $reg->fill(array_intersect_key($d, array_flip(['name', 'father_name', 'gender', 'mobile', 'cnic', 'email', 'city', 'program_id', 'slot_id', 'coupon_code'])));
                $reg->forceFill([
                    'id' => $id, 'branch_id' => $branchId, 'link_id' => $link->id, 'reference' => $reference, 'token_hash' => OnlineTokens::hash(OnlineTokens::forRow('reg', $id)),
                    'status' => 'pending', 'whatsapp_opt_in' => (bool) ($d['whatsapp_opt_in'] ?? false), 'photo_path' => $photoPath, 'channel' => $link->channel, 'utm' => $utm,
                    'locale' => ($d['locale'] ?? 'en') === 'ur' ? 'ur' : 'en', 'idempotency_key' => $nonce, 'lead_id' => $lead->id, 'ip_hash' => $ipHash,
                ]);
                $reg->save();

                DB::table('online_links')->where('id', $link->id)->increment('submissions');
                $this->audit->log('online.registration_received', $reg, ['reference' => $reference, 'link' => $link->code], null, $companyId);

                return [$reg, true];
            }));
        } catch (Throwable $e) {
            if ($photoPath !== null) {
                StudentFiles::disk()->delete($photoPath);
            }
            throw $e;
        }

        if (! $created && $photoPath !== null) {
            StudentFiles::disk()->delete($photoPath); // the first submission keeps its own photo
        }

        if ($created) {
            $this->messages->toApplicant('registered', $reg->lead_id, $companyId, $branchId, $reg->locale,
                ['reference' => $reg->reference, 'link' => OnlineTokens::statusUrl($reg->id)], 'reg:'.$reg->id);
            $this->messages->toStaff($companyId, $branchId, 'New online registration', 'نئی آن لائن رجسٹریشن', $reg->name.' · '.$reg->reference, '/online/'.$reg->id, 'online-reg:'.$reg->id);
        }

        return [$reg, $created];
    }

    /** Staff correction while pending. @param array<string, mixed> $d */
    public function update(OnlineRegistration $reg, array $d, User $by): OnlineRegistration
    {
        return DB::transaction(function () use ($reg, $d) {
            $reg = OnlineRegistration::query()->lockForUpdate()->findOrFail($reg->id);
            $this->assertPending($reg);
            $before = $reg->only(array_keys($d));
            $reg->fill($d);
            $reg->whatsapp_opt_in = (bool) ($d['whatsapp_opt_in'] ?? $reg->whatsapp_opt_in);
            $dirty = array_keys($reg->getDirty());
            $reg->save();

            if ($dirty !== []) {
                $this->audit->log('online.registration_edited', $reg, ['fields' => $dirty, 'old' => array_intersect_key($before, array_flip($dirty))]);
            }

            return $reg;
        });
    }

    /**
     * Approve: the student is admitted through StudentService (same rules, numbering and duplicate checks as the wizard), the photo is copied
     * to the student's documents, the inquiry is marked admitted. All in one transaction; the applicant message goes after the commit.
     */
    public function approve(OnlineRegistration $reg, User $by, bool $confirmDuplicates): Student
    {
        $student = DB::transaction(function () use ($reg, $by, $confirmDuplicates) {
            $reg = OnlineRegistration::query()->lockForUpdate()->findOrFail($reg->id);
            $this->assertPending($reg);
            $data = $this->admissionData($reg, $confirmDuplicates);

            $files = [];
            if ($reg->photo_path !== null && StudentFiles::disk()->exists($reg->photo_path)) {
                $tmp = tempnam(sys_get_temp_dir(), 'onl');
                file_put_contents($tmp, StudentFiles::disk()->get($reg->photo_path));
                $files['photo'] = new UploadedFile($tmp, basename($reg->photo_path), null, null, true);
            }

            $student = app(StudentService::class)->admit($data, $files, $by);
            $reg->forceFill(['status' => 'approved', 'student_id' => $student->id, 'reviewed_by' => $by->id, 'reviewed_at' => now()])->save();

            if ($reg->lead_id !== null) {
                $this->leadService->markAdmitted($student->id, $reg->lead_id);
            }

            $this->audit->log('online.registration_approved', $reg, ['reference' => $reg->reference, 'student' => $student->admission_no]);

            return $student;
        });

        $this->messages->toApplicant('approved', $reg->lead_id, (string) $reg->company_id, (string) $reg->branch_id, $reg->locale, ['reference' => $reg->reference], 'reg-ok:'.$reg->id);

        return $student;
    }

    public function reject(OnlineRegistration $reg, string $reason, User $by, bool $notify): OnlineRegistration
    {
        $reason = mb_substr(trim($reason), 0, 300);
        if ($reason === '') {
            throw RuleViolation::because('reject_reason_required', __('Please write why this registration is rejected.'));
        }

        $reg = DB::transaction(function () use ($reg, $reason, $by) {
            $reg = OnlineRegistration::query()->lockForUpdate()->findOrFail($reg->id);
            $this->assertPending($reg);
            $reg->forceFill(['status' => 'rejected', 'reject_reason' => $reason, 'reviewed_by' => $by->id, 'reviewed_at' => now()])->save();

            // an inquiry that only exists because of this form (still "new") is closed as lost with the same reason
            $lead = $reg->lead_id ? Lead::query()->find($reg->lead_id) : null;
            if ($lead !== null && $lead->status === 'new') {
                $this->leadService->changeStatus($lead, 'lost', 'Online registration rejected: '.$reason, $by);
            }

            $this->audit->log('online.registration_rejected', $reg, ['reference' => $reg->reference, 'reason' => $reason]);

            return $reg;
        });

        if ($notify) {
            $this->messages->toApplicant('rejected', $reg->lead_id, (string) $reg->company_id, (string) $reg->branch_id, $reg->locale, ['reference' => $reg->reference], 'reg-no:'.$reg->id);
        }

        return $reg;
    }

    /** Same mobile / CNIC already on file in the company (students, inquiries, other online registrations). Staff only. */
    public function duplicates(OnlineRegistration $reg): array
    {
        $companyId = (string) $reg->company_id;
        $students = DB::table('contact_points as cp')->join('students as s', 's.id', '=', 'cp.student_id')
            ->where('cp.company_id', $companyId)->where('cp.value', $reg->mobile)->whereNull('s.deleted_at')
            ->limit(5)->get(['s.id', 's.admission_no', 's.first_name', 's.last_name', 's.branch_id'])
            ->map(fn ($s) => ['kind' => 'student', 'id' => $s->id, 'label' => trim($s->first_name.' '.$s->last_name).' · '.$s->admission_no, 'same' => 'mobile'])->all();

        if ($reg->cnic !== null) {
            $byCnic = DB::table('students')->where('company_id', $companyId)->where('cnic', $reg->cnic)->whereNull('deleted_at')->limit(3)
                ->get(['id', 'admission_no', 'first_name', 'last_name'])->map(fn ($s) => ['kind' => 'student', 'id' => $s->id, 'label' => trim($s->first_name.' '.$s->last_name).' · '.$s->admission_no, 'same' => 'cnic'])->all();
            $students = array_merge($students, $byCnic);
        }

        $others = DB::table('online_registrations')->where('company_id', $companyId)->where('mobile', $reg->mobile)->where('id', '!=', $reg->id)
            ->orderByDesc('created_at')->limit(5)->get(['id', 'reference', 'name', 'status'])
            ->map(fn ($r) => ['kind' => 'registration', 'id' => $r->id, 'label' => $r->name.' · '.$r->reference.' · '.$r->status, 'same' => 'mobile'])->all();

        return array_values(array_merge($students, $others));
    }

    /** Admission wizard payload built from the registration; validated with the students module's own rules. @return array<string, mixed> */
    private function admissionData(OnlineRegistration $reg, bool $confirmDuplicates): array
    {
        $parts = preg_split('/\s+/', trim($reg->name), 2) ?: [''];
        $contacts = [['kind' => 'mobile', 'value' => $reg->mobile, 'is_primary' => true, 'sms_opt_in' => $reg->whatsapp_opt_in, 'whatsapp_opt_in' => $reg->whatsapp_opt_in]];
        if ($reg->email !== null) {
            $contacts[] = ['kind' => 'email', 'value' => $reg->email, 'is_primary' => true, 'email_opt_in' => $reg->whatsapp_opt_in];
        }

        $data = [
            'first_name' => mb_substr($parts[0], 0, 60), 'last_name' => isset($parts[1]) ? mb_substr($parts[1], 0, 60) : null, 'gender' => $reg->gender,
            'cnic' => $reg->cnic, 'admitted_on' => now()->toDateString(), 'branch_id' => $reg->branch_id, 'address' => $reg->city,
            'applied_program_ids' => $reg->program_id ? [$reg->program_id] : [], 'contacts' => $contacts, 'confirm_duplicates' => $confirmDuplicates,
            'guardians' => $reg->father_name ? [['name' => $reg->father_name, 'relationship' => 'father', 'is_primary' => true]] : [],
        ];

        $rules = StudentRules::person() + StudentRules::contacts('contacts', 12, true) + StudentRules::guardians() + ['branch_id' => ['required', 'uuid'], 'confirm_duplicates' => ['boolean']];
        $v = Validator::make($data, $rules);
        if ($v->fails()) {
            throw RuleViolation::because('online_incomplete', __('Please correct the registration first: :error', ['error' => $v->errors()->first()]));
        }

        return $v->validated();
    }

    private function assertPending(OnlineRegistration $reg): void
    {
        if ($reg->status !== 'pending') {
            throw RuleViolation::because('online_not_pending', __('This registration was already reviewed.'));
        }
    }

    public static function uniqueReference(string $prefix, string $table, string $companyId): string
    {
        for ($i = 0; $i < 8; $i++) {
            $ref = OnlineTokens::reference($prefix);
            if (! DB::table($table)->where('company_id', $companyId)->where('reference', $ref)->exists()) {
                return $ref;
            }
        }

        throw new \RuntimeException('Could not generate a unique reference.');
    }
}
