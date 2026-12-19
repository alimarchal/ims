<?php

namespace App\Services\Messaging;

use App\Models\Student\Student;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

/** Selects the students of an announcement / bulk reminder. Tenant + branch scopes of Student always apply; extra branch filter is checked against the user's branches. */
final class AudienceQuery
{
    /**
     * @param  array{branch_id?: ?string, program_id?: ?string, statuses?: list<string>, fee?: ?string, due_days?: ?int, student_ids?: list<string>}  $f
     * @param  list<string>  $accessibleBranches
     */
    public static function students(array $f, array $accessibleBranches): Builder
    {
        $q = Student::query();
        $statuses = array_values(array_filter((array) ($f['statuses'] ?? ['active'])));

        if ($statuses !== []) {
            $q->whereIn('students.status_id', DB::table('student_statuses')->where('company_id', app(CurrentTenant::class)->companyId())->whereIn('code', $statuses)->select('id'));
        }

        if (! empty($f['branch_id']) && in_array($f['branch_id'], $accessibleBranches, true)) {
            $q->where('students.branch_id', $f['branch_id']);
        }

        if (! empty($f['program_id'])) {
            $q->whereHas('enrollments', fn ($e) => $e->where('program_id', $f['program_id'])->whereIn('status', ['active', 'frozen']));
        }

        $fee = $f['fee'] ?? 'any';
        if ($fee === 'overdue') {
            $q->whereHas('invoices', fn ($i) => $i->whereIn('status', ['issued', 'partial'])->where('balance', '>', 0)->where('due_date', '<', now()->toDateString()));
        } elseif ($fee === 'due_soon') {
            $days = max(1, min(60, (int) ($f['due_days'] ?? 7)));
            $q->whereHas('invoices', fn ($i) => $i->whereIn('status', ['scheduled', 'issued', 'partial'])->where('balance', '>', 0)
                ->whereBetween('due_date', [now()->toDateString(), now()->addDays($days)->toDateString()]));
        } elseif ($fee === 'any_due') {
            $q->whereHas('invoices', fn ($i) => $i->whereIn('status', ['issued', 'partial'])->where('balance', '>', 0));
        }

        if (! empty($f['student_ids'])) {
            $q->whereIn('students.id', array_slice((array) $f['student_ids'], 0, 500));
        }

        return $q;
    }

    /**
     * Students reachable per channel (own opted-in contact or a guardian's), respecting consent.
     *
     * @return array{total: int, sms: int, whatsapp: int, email: int}
     */
    public static function counts(Builder $audience): array
    {
        $out = ['total' => (clone $audience)->count(), 'sms' => 0, 'whatsapp' => 0, 'email' => 0];

        foreach (['sms' => 'mobile', 'whatsapp' => 'mobile', 'email' => 'email'] as $channel => $kind) {
            $cp = fn ($w) => $w->select(DB::raw(1))->from('contact_points as cp')->where('cp.is_active', true)->where('cp.kind', $kind)->where('cp.'.$channel.'_opt_in', true);
            $out[$channel] = (clone $audience)->where(fn ($q) => $q
                ->whereExists(fn ($w) => $cp($w)->whereColumn('cp.student_id', 'students.id'))
                ->orWhereExists(fn ($w) => $cp($w)->join('student_guardians as sg', 'sg.guardian_id', '=', 'cp.guardian_id')->whereColumn('sg.student_id', 'students.id')))
                ->count();
        }

        return $out;
    }
}
