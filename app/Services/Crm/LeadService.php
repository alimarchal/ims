<?php

namespace App\Services\Crm;

use App\Exceptions\RuleViolation;
use App\Models\Crm\Lead;
use App\Models\Crm\LeadActivity;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Inquiry rules: create, edit, pipeline moves, assignment and the hand-over to the admission wizard. */
final class LeadService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly Notifier $notifier) {}

    /**
     * @param  array<string, mixed>  $d  validated input (see LeadRequest)
     */
    public function create(array $d, User $by): Lead
    {
        return DB::transaction(function () use ($d, $by): Lead {
            $lead = new Lead;
            $lead->fill($this->attributes($d));
            $lead->forceFill(['id' => (string) Str::uuid7(), 'status' => 'new', 'created_by' => $by->id, 'branch_id' => $this->branchFor($d), 'assigned_to' => $this->assignee($d['assigned_to'] ?? null, $this->branchFor($d))]);
            $this->applyConsent($lead, (bool) ($d['consent_messages'] ?? false));
            $lead->save();
            $this->syncPrograms($lead, (array) ($d['program_ids'] ?? []));
            $this->log($lead, 'created', null, $by);

            if ($lead->assigned_to !== null && $lead->assigned_to !== $by->id) {
                $this->notifyAssignee($lead);
            }

            return $lead;
        });
    }

    /** @param  array<string, mixed>  $d */
    public function update(Lead $lead, array $d, User $by): Lead
    {
        return DB::transaction(function () use ($lead, $d): Lead {
            $lead->fill($this->attributes($d));

            if (array_key_exists('consent_messages', $d)) {
                $this->applyConsent($lead, (bool) $d['consent_messages']);
            }

            $lead->save();

            if (array_key_exists('program_ids', $d)) {
                $this->syncPrograms($lead, (array) $d['program_ids']);
            }

            return $lead;
        });
    }

    /** @param  list<string>  $ids */
    private function syncPrograms(Lead $lead, array $ids): void
    {
        $lead->programs()->syncWithPivotValues(array_values(array_unique($ids)), ['company_id' => $lead->company_id]);
    }

    public function changeStatus(Lead $lead, string $status, ?string $reason, User $by): Lead
    {
        if (! in_array($status, Lead::STATUSES, true)) {
            throw RuleViolation::because('lead_status', __('Unknown status.'));
        }

        if ($lead->status === 'admitted' && $status !== 'admitted') {
            throw RuleViolation::because('lead_admitted', __('This inquiry is already admitted. Open the student instead.'));
        }

        if ($status === 'lost' && trim((string) $reason) === '') {
            throw RuleViolation::because('lost_reason_required', __('Please write why this inquiry was lost.'));
        }

        return DB::transaction(function () use ($lead, $status, $reason, $by): Lead {
            $old = $lead->status;
            $lead->forceFill(['status' => $status, 'lost_reason' => $status === 'lost' ? mb_substr(trim((string) $reason), 0, 200) : null,
                'admitted_at' => $status === 'admitted' ? now() : null])->save();
            $this->log($lead, 'status', $old.' -> '.$status.($status === 'lost' ? ': '.$lead->lost_reason : ''), $by);

            return $lead;
        });
    }

    public function assign(Lead $lead, ?int $userId, User $by): Lead
    {
        $assignee = $this->assignee($userId, (string) $lead->branch_id);

        return DB::transaction(function () use ($lead, $assignee, $by): Lead {
            $lead->forceFill(['assigned_to' => $assignee])->save();
            $name = $assignee ? (string) DB::table('users')->where('id', $assignee)->value('name') : '-';
            $this->log($lead, 'assignment', $name, $by);

            if ($assignee !== null && $assignee !== $by->id) {
                $this->notifyAssignee($lead);
            }

            return $lead;
        });
    }

    public function note(Lead $lead, string $kind, string $body, User $by, ?string $followUp = null): void
    {
        DB::transaction(function () use ($lead, $kind, $body, $by, $followUp): void {
            $this->log($lead, $kind, $body, $by);

            if ($followUp !== null) {
                $lead->forceFill(['next_follow_up_on' => $followUp])->save();
            }

            if ($lead->status === 'new' && in_array($kind, ['call', 'whatsapp'], true)) {
                $lead->forceFill(['status' => 'contacted'])->save();
                $this->log($lead, 'status', 'new -> contacted', $by);
            }
        });
    }

    /**
     * What the admission wizard (`students.create?lead=...`) starts with.
     *
     * @return array<string, string>
     */
    public function prefill(Lead $lead): array
    {
        $parts = preg_split('/\s+/', trim($lead->name), 2) ?: [''];
        $programs = $lead->programs()->pluck('programs.id')->all();

        return array_filter([
            'first_name' => $parts[0] ?? '', 'last_name' => $parts[1] ?? '', 'mobile' => (string) $lead->phone, 'email' => (string) $lead->email,
            'branch_id' => (string) $lead->branch_id, 'referral' => $lead->source, 'programs' => implode(',', $programs), 'lead' => (string) $lead->id,
        ], fn ($v) => $v !== '');
    }

    /** StudentAdmitted: mark the matching open inquiry as admitted (by id remembered at convert time, else by phone / e-mail). */
    public function markAdmitted(string $studentId, ?string $leadId = null): int
    {
        return $this->tenant->withoutTenancy(fn () => DB::transaction(function () use ($studentId, $leadId): int {
            $student = DB::table('students')->where('id', $studentId)->first(['id', 'company_id']);

            if ($student === null) {
                return 0;
            }

            $values = DB::table('contact_points')->where('company_id', $student->company_id)->where('student_id', $studentId)->where('is_active', true)->pluck('value')->all();
            $q = DB::table('leads')->where('company_id', $student->company_id)->whereNull('deleted_at')->whereIn('status', Lead::OPEN)
                ->where(fn ($w) => $w->when($leadId, fn ($x) => $x->orWhere('id', $leadId))
                    ->when($values !== [], fn ($x) => $x->orWhereIn('phone', $values)->orWhereIn('phone2', $values)->orWhereIn('email', $values)));
            $ids = $q->orderBy('id')->lockForUpdate()->pluck('id')->all();

            foreach ($ids as $id) {
                DB::table('leads')->where('id', $id)->update(['status' => 'admitted', 'student_id' => $studentId, 'admitted_at' => now(), 'next_follow_up_on' => null, 'updated_at' => now()]);
                DB::table('lead_activities')->insert(['id' => (string) Str::uuid7(), 'company_id' => $student->company_id, 'lead_id' => $id, 'kind' => 'converted', 'body' => 'Admitted', 'user_id' => null, 'created_at' => now()]);
            }

            return count($ids);
        }));
    }

    public function log(Lead $lead, string $kind, ?string $body, ?User $by): void
    {
        $a = new LeadActivity;
        $a->forceFill(['id' => (string) Str::uuid7(), 'lead_id' => $lead->id, 'kind' => $kind, 'body' => $body !== null ? mb_substr($body, 0, 1000) : null, 'user_id' => $by?->id])->save();
    }

    /** @param  array<string, mixed>  $d */
    private function attributes(array $d): array
    {
        $a = [];

        foreach (['name', 'source', 'preferred_time', 'notes', 'next_follow_up_on'] as $k) {
            if (array_key_exists($k, $d)) {
                $a[$k] = is_string($d[$k]) ? trim($d[$k]) ?: null : $d[$k];
            }
        }

        foreach (['phone', 'phone2'] as $k) {
            if (array_key_exists($k, $d)) {
                $a[$k] = Phone::normalize($d[$k] ?? null);
            }
        }

        if (array_key_exists('email', $d)) {
            $a['email'] = Phone::email($d['email'] ?? null);
        }

        return $a;
    }

    private function applyConsent(Lead $lead, bool $agreed): void
    {
        if ($agreed && ! $lead->consent_whatsapp) {
            $lead->forceFill(['consent_whatsapp' => true, 'consent_sms' => true, 'consent_email' => $lead->email !== null, 'consent_at' => now()]);
        } elseif (! $agreed) {
            $lead->forceFill(['consent_whatsapp' => false, 'consent_sms' => false, 'consent_email' => false]);
        }
    }

    /** @param  array<string, mixed>  $d */
    private function branchFor(array $d): string
    {
        $current = $this->tenant->branchId();

        if ($current !== null) {
            return $current;
        }

        $branch = (string) ($d['branch_id'] ?? '');

        if ($branch === '' || ! in_array($branch, $this->tenant->accessibleBranchIds($this->tenant->user()), true)) {
            throw RuleViolation::because('branch_required', __('Choose a branch first.'));
        }

        return $branch;
    }

    /** A staff member of this company who works in the branch (or sees every branch); otherwise refused. */
    private function assignee(mixed $userId, string $branchId): ?int
    {
        if ($userId === null || $userId === '') {
            return null;
        }

        $ok = $this->notifier->recipients('crm.view', (string) $this->tenant->companyId(), $branchId)->contains(fn (User $u) => $u->id === (int) $userId);

        if (! $ok) {
            throw RuleViolation::because('invalid_assignee', __('That person cannot take inquiries of this branch.'));
        }

        return (int) $userId;
    }

    private function notifyAssignee(Lead $lead): void
    {
        Notifier::safely(function () use ($lead): void {
            $user = User::query()->forCompany((string) $lead->company_id)->find($lead->assigned_to);

            if ($user !== null) {
                $this->notifier->toUsers([$user], new ImsNotification(
                    level: 'info', title: ['en' => 'Inquiry assigned to you', 'ur' => 'انکوائری آپ کو سونپی گئی'], body: ['en' => $lead->name, 'ur' => $lead->name],
                    url: '/crm/leads/'.$lead->id, companyId: (string) $lead->company_id, branchId: (string) $lead->branch_id, dedupeKey: 'lead-assigned:'.$lead->id.':'.$lead->assigned_to,
                ));
            }
        });
    }
}
