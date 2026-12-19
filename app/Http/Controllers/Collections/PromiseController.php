<?php

namespace App\Http\Controllers\Collections;

use App\Exceptions\RuleViolation;
use App\Http\Controllers\Controller;
use App\Http\Requests\Collections\PromiseRequest;
use App\Models\Billing\Invoice;
use App\Models\Collections\FeePromise;
use App\Models\Student\Student;
use App\Support\Flash;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\DB;

/** "Will pay on <date>" notes. One open promise per student (or per invoice): a new one replaces the old one. */
class PromiseController extends Controller
{
    public function store(PromiseRequest $request): RedirectResponse
    {
        $data = $request->validated();
        $student = Student::query()->findOrFail($data['student_id']); // branch/company scoped: another branch = 404

        if (! empty($data['invoice_id'])) {
            $invoice = Invoice::query()->where('student_id', $student->id)->findOrFail($data['invoice_id']);
            if (! in_array($invoice->status->value, ['issued', 'partial', 'scheduled'], true)) {
                throw new RuleViolation('promise_invoice_settled', __('This invoice has nothing left to pay.'));
            }
        }

        DB::transaction(function () use ($student, $data, $request): void {
            FeePromise::query()->where('student_id', $student->id)->where('status', 'open')
                ->when(! empty($data['invoice_id']), fn ($q) => $q->where('invoice_id', $data['invoice_id']), fn ($q) => $q->whereNull('invoice_id'))
                ->update(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => $request->user()->id]);

            $promise = new FeePromise(['student_id' => $student->id, 'invoice_id' => $data['invoice_id'] ?? null,
                'promised_date' => $data['promised_date'], 'note' => $data['note'] ?? null]);
            $promise->forceFill(['branch_id' => $student->branch_id, 'status' => 'open', 'created_by' => $request->user()->id])->save();
        });

        return Flash::back('success', __('Saved: :name will pay on :date.', ['name' => $student->full_name, 'date' => CarbonImmutable::parse($data['promised_date'])->format('d-M-Y')]));
    }

    public function destroy(FeePromise $promise): RedirectResponse
    {
        if ($promise->status !== 'open') {
            return Flash::back('info', __('This promise was already cancelled.'));
        }
        $promise->forceFill(['status' => 'cancelled', 'cancelled_at' => now(), 'cancelled_by' => request()->user()->id])->save();

        return Flash::back('success', __('Promise cancelled: the student is back on the list.'));
    }
}
