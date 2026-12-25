<?php

namespace App\Services\Crm;

use App\Exceptions\RuleViolation;
use App\Models\Crm\Appointment;
use App\Models\Crm\Lead;
use App\Models\Student\Student;
use App\Models\User;
use App\Services\Messaging\MessagingSettings;
use App\Services\Notifications\Notifier;
use App\Support\Database\Sql;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Booking rules for counselling / visits / demo classes / fee follow-ups: conflicts are WARNINGS (same person or room at the same time). */
final class AppointmentService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly LeadService $leads, private readonly Notifier $notifier) {}

    /**
     * Scheduled appointments of the same staff member or room that overlap [start, start + duration).
     *
     * @return list<Appointment>
     */
    public function conflicts(CarbonImmutable $start, int $duration, ?int $staffId, ?string $roomId, ?string $exceptId = null, ?string $branchId = null): array
    {
        if ($staffId === null && $roomId === null) {
            return [];
        }

        $end = $start->addMinutes($duration);

        return Appointment::query()->with(['staff:id,name', 'room:id,name'])
            ->when($branchId, fn ($q) => $q->where('appointments.branch_id', $branchId))
            ->where('status', 'scheduled')->when($exceptId, fn ($q) => $q->where('id', '!=', $exceptId))
            ->where('starts_at', '<', $end)->whereRaw(Sql::addMinutes('starts_at', 'duration_minutes').' > ?', [$start])
            ->where(fn ($q) => $q->when($staffId, fn ($x) => $x->orWhere('staff_id', $staffId))->when($roomId, fn ($x) => $x->orWhere('room_id', $roomId)))
            ->orderBy('starts_at')->limit(5)->get()->all();
    }

    /** @param  array<string, mixed>  $d */
    public function create(array $d, User $by): Appointment
    {
        return DB::transaction(function () use ($d, $by): Appointment {
            $a = new Appointment;
            $this->fillFrom($a, $d);
            $a->forceFill(['id' => (string) Str::uuid7(), 'status' => 'scheduled', 'created_by' => $by->id, 'branch_id' => $this->branchFor($d)]);
            $a->save();

            if ($a->lead_id !== null) {
                $lead = Lead::query()->find($a->lead_id);

                if ($lead !== null) {
                    if (in_array($lead->status, ['new', 'contacted'], true)) {
                        $this->leads->changeStatus($lead, 'appointment', null, $by);
                    }

                    $this->leads->log($lead, 'appointment', $a->kind.' '.$a->starts_at->setTimezone(MessagingSettings::timezone((string) $a->company_id))->format('d-M-Y H:i'), $by);
                }
            }

            return $a;
        });
    }

    /** @param  array<string, mixed>  $d */
    public function update(Appointment $a, array $d): Appointment
    {
        if ($a->status !== 'scheduled') {
            throw RuleViolation::because('appointment_closed', __('Only a scheduled appointment can be changed.'));
        }

        $moved = isset($d['starts_at']) && CarbonImmutable::parse($d['starts_at'])->ne($a->starts_at);
        $this->fillFrom($a, $d);

        if ($moved) {
            $a->forceFill(['reminder_sent_at' => null, 'staff_notified_at' => null]);
        }

        $a->save();

        return $a;
    }

    public function setStatus(Appointment $a, string $status, User $by): Appointment
    {
        if (! in_array($status, Appointment::STATUSES, true)) {
            throw RuleViolation::because('appointment_status', __('Unknown status.'));
        }

        $a->forceFill(['status' => $status])->save();

        if ($status === 'done' && $a->lead_id !== null && in_array($a->kind, ['counselling', 'visit', 'demo_class'], true)) {
            $lead = Lead::query()->find($a->lead_id);

            if ($lead !== null && in_array($lead->status, ['new', 'contacted', 'appointment'], true)) {
                $this->leads->changeStatus($lead, 'visited', null, $by);
            }
        }

        return $a;
    }

    /** @param  array<string, mixed>  $d */
    private function fillFrom(Appointment $a, array $d): void
    {
        $lead = isset($d['lead_id']) && $d['lead_id'] !== null ? Lead::query()->find($d['lead_id']) : null;
        $student = isset($d['student_id']) && $d['student_id'] !== null ? Student::query()->find($d['student_id']) : null;

        if (($d['lead_id'] ?? null) !== null && $lead === null || ($d['student_id'] ?? null) !== null && $student === null) {
            throw RuleViolation::because('unknown_person', __('That person was not found in this branch.'));
        }

        $a->fill(array_intersect_key($d, array_flip(['kind', 'starts_at', 'duration_minutes', 'notes', 'remind_before_minutes'])));
        $a->contact_name = trim((string) ($d['contact_name'] ?? ($lead?->name ?? ($student ? trim($student->first_name.' '.$student->last_name) : $a->contact_name))));
        $a->contact_phone = Phone::normalize($d['contact_phone'] ?? null) ?? ($lead?->phone);

        if (array_key_exists('lead_id', $d)) {
            $a->lead_id = $lead?->id;
        }

        if (array_key_exists('student_id', $d)) {
            $a->student_id = $student?->id;
        }

        if (array_key_exists('staff_id', $d)) {
            $staff = $d['staff_id'] === null || $d['staff_id'] === '' ? null : (int) $d['staff_id'];
            $branch = $a->branch_id ?: $this->branchFor($d);

            if ($staff !== null && ! $this->notifier->recipients('appointments.view', (string) $this->tenant->companyId(), (string) $branch)->contains(fn (User $u) => $u->id === $staff)) {
                throw RuleViolation::because('invalid_staff', __('That person cannot take appointments in this branch.'));
            }

            $a->staff_id = $staff;
        }

        if (array_key_exists('room_id', $d)) {
            $a->room_id = $d['room_id'] ?: null;
        }

        if ($a->contact_name === '') {
            throw RuleViolation::because('contact_required', __('Who is this appointment with?'));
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
}
