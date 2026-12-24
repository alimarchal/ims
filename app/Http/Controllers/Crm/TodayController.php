<?php

namespace App\Http\Controllers\Crm;

use App\Http\Controllers\Controller;
use App\Models\Billing\Invoice;
use App\Models\Crm\Appointment;
use App\Models\Crm\Lead;
use App\Services\Messaging\MessagingSettings;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Inertia\Inertia;
use Inertia\Response;

/** The receptionist's "Today" list: appointments, inquiries to call back, unassigned new inquiries and fees to collect. */
class TodayController extends Controller
{
    use CrmSupport;

    public function __invoke(Request $request): Response
    {
        $tz = MessagingSettings::timezone();
        $start = CarbonImmutable::now($tz)->startOfDay();
        $today = $start->toDateString();
        $user = $request->user();

        $appointments = $user->can('appointments.view')
            ? Appointment::query()->with(['staff:id,name'])->where('starts_at', '>=', $start->setTimezone(config('app.timezone')))->where('starts_at', '<', $start->addDay()->setTimezone(config('app.timezone')))->orderBy('starts_at')->limit(60)->get()
            : collect();

        $followUps = Lead::query()->with(['assignee:id,name'])->whereIn('status', Lead::OPEN)->whereDate('next_follow_up_on', '<=', $today)->orderBy('next_follow_up_on')->limit(40)->get();
        $unassigned = Lead::query()->where('status', 'new')->whereNull('assigned_to')->orderBy('created_at')->limit(15)->get(['id', 'name', 'phone', 'created_at']);

        $fees = $user->can('invoices.view')
            ? Invoice::query()->with(['student:id,first_name,last_name'])->whereIn('status', ['issued', 'partial'])->where('balance', '>', 0)->whereDate('due_date', '<=', $today)->orderBy('due_date')->limit(12)->get()
            : collect();

        return Inertia::render('Crm/Today', [
            'today' => $today,
            'appointments' => $appointments->map(fn (Appointment $a) => [
                'id' => $a->id, 'kind' => $a->kind, 'status' => $a->status, 'name' => $a->contact_name, 'phone' => $a->contact_phone, 'time' => $a->starts_at->setTimezone($tz)->format('H:i'),
                'duration' => $a->duration_minutes, 'staff' => $a->staff?->name, 'lead_id' => $a->lead_id,
            ])->all(),
            'follow_ups' => $followUps->map(fn (Lead $l) => ['id' => $l->id, 'name' => $l->name, 'phone' => $l->phone, 'due' => $l->next_follow_up_on?->toDateString(), 'status' => $l->status, 'assignee' => $l->assignee?->name])->all(),
            'unassigned' => $unassigned->map(fn ($l) => ['id' => $l->id, 'name' => $l->name, 'phone' => $l->phone, 'created_at' => $l->created_at?->toIso8601String()])->all(),
            'fees' => $fees->map(fn (Invoice $i) => ['id' => $i->id, 'student_id' => $i->student_id, 'student' => trim(($i->student?->first_name ?? '').' '.($i->student?->last_name ?? '')), 'due' => $i->due_date?->toDateString(), 'balance' => (float) $i->balance])->all(),
            'can' => ['manage' => $user->can('crm.manage'), 'appointments' => $user->can('appointments.manage'), 'invoices' => $user->can('invoices.view') && Route::has('invoices.show'), 'students' => $user->can('students.view')],
        ]);
    }
}
