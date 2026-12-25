<?php

namespace App\Http\Controllers\Collections;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collections\ReminderRequest;
use App\Models\Student\Student;
use App\Services\Billing\BillingSettings;
use App\Services\Collections\DeskQuery;
use App\Services\Messaging\Messenger;
use App\Support\Database\Sql;
use App\Support\Flash;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/**
 * Fee reminders from the desk (one student or the ticked ones). The channel is ONE of WhatsApp / SMS / e-mail; Messaging queues it only when the
 * student (or a guardian) has opted in to that channel, otherwise it logs a "skipped: no consent" row and nothing is sent.
 * A student is reminded at most once per day per channel (dedupe key), so a double tap cannot spam.
 */
class ReminderController extends Controller
{
    public function store(ReminderRequest $request): RedirectResponse
    {
        if (! class_exists(Messenger::class)) {
            throw new RuleViolation('messaging_missing', __('Messaging is not installed: reminders cannot be sent.'));
        }
        $ids = $request->validated('student_ids');
        $channel = (string) $request->validated('channel');
        $students = Student::query()->whereIn('id', $ids)->get(); // scoped to the current company / branch
        $desk = DeskQuery::make();
        $tenant = app(CurrentTenant::class);

        // one aggregate for everybody: what is due now (promised-for-later students are skipped on purpose)
        $due = DB::query()->fromSub($desk->base(null, $desk->today, promises: 'visible'), 'd')
            ->whereIn('student_id', $students->pluck('id')->all())
            ->selectRaw('student_id, sum(balance) AS amount, min(due_date) AS oldest, '.Sql::join("NULLIF(program_name, '')", distinct: true).' AS programs')->groupBy('student_id')->get()->keyBy('student_id');

        $messenger = app(Messenger::class);
        $n = ['queued' => 0, 'no_consent' => 0, 'already' => 0, 'nothing_due' => 0, 'missing' => count($ids) - $students->count()];

        foreach ($students as $student) {
            $row = $due[$student->id] ?? null;
            if ($row === null) {
                $n['nothing_due']++;

                continue;
            }
            $overdue = (string) $row->oldest < $desk->today;
            $template = $overdue ? BillingSettings::for($student->company_id, $student->branch_id)->reminderTemplate() : 'fee_due_soon';
            $made = $messenger->queue($template, $student, [
                'student_name' => $student->full_name, 'admission_no' => $student->admission_no,
                // the fee templates read {balance} and {course}; {amount} is kept for templates edited before
                'amount' => number_format((float) $row->amount, 0), 'balance' => 'Rs '.number_format((float) $row->amount, 0),
                'course' => (string) ($row->programs ?? ''), 'due_date' => CarbonImmutable::parse($row->oldest)->format('d-M-Y'),
                '_dedupe' => 'desk:'.$student->id.':'.$desk->today, '_created_by' => $tenant->user()?->id,
            ], [$channel]);

            if ($made === []) {
                $n['already']++;
            } elseif (collect($made)->contains(fn ($m) => ($m->status->value ?? $m->status) === 'queued')) {
                $n['queued']++;
            } else {
                $n['no_consent']++;
            }
        }

        $parts = [];
        $n['queued'] > 0 && $parts[] = __(':n reminder(s) queued.', ['n' => $n['queued']]);
        $n['no_consent'] > 0 && $parts[] = __(':n without consent for this channel (not sent).', ['n' => $n['no_consent']]);
        $n['already'] > 0 && $parts[] = __(':n already reminded today.', ['n' => $n['already']]);
        $n['nothing_due'] > 0 && $parts[] = __(':n have nothing due now.', ['n' => $n['nothing_due']]);
        $n['missing'] > 0 && $parts[] = __(':n moved to another branch or archived (not sent).', ['n' => $n['missing']]);

        return Flash::back($n['queued'] > 0 ? 'success' : 'warning', implode(' ', $parts) ?: __('Nothing was sent.'));
    }
}
