<?php

namespace App\Services\Crm;

use App\Models\Crm\Appointment;
use App\Models\Crm\Lead;
use App\Models\Student\Student;
use App\Models\User;
use App\Notifications\ImsNotification;
use App\Services\Messaging\MessagingSettings;
use App\Services\Notifications\Notifier;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Run by `ims:crm:appointment-reminders` every few minutes. For each scheduled appointment that starts within its reminder window:
 *  - the contact gets a message through the Messenger (leads and students only when they consented; plain phone-only contacts get nothing),
 *  - the staff member gets an in-app notification (sound by level: warning).
 * Both happen once per appointment (reminder_sent_at / staff_notified_at).
 */
final class AppointmentReminders
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly CrmMessenger $messenger, private readonly Notifier $notifier) {}

    /** @return array{contacts: int, staff: int} */
    public function run(?\DateTimeInterface $now = null): array
    {
        $now = CarbonImmutable::instance($now ?? now());
        $out = ['contacts' => 0, 'staff' => 0];

        $rows = $this->tenant->withoutTenancy(fn () => Appointment::withoutGlobalScopes()->where('status', 'scheduled')
            ->where('starts_at', '>', $now)->where('starts_at', '<=', $now->addDays(7))->where(fn ($q) => $q->whereNull('reminder_sent_at')->orWhereNull('staff_notified_at'))
            ->orderBy('starts_at')->limit(500)->get());

        foreach ($rows as $a) {
            $lead = $a->lead_id ? $this->tenant->withoutTenancy(fn () => Lead::withoutGlobalScopes()->find($a->lead_id)) : null;
            $student = $a->student_id ? $this->tenant->withoutTenancy(fn () => Student::withoutGlobalScopes()->find($a->student_id)) : null;
            $window = $a->remind_before_minutes;

            if ($window !== null && $a->reminder_sent_at === null && $a->starts_at->lte($now->addMinutes($window))) {
                $this->tenant->runAs((string) $a->company_id, null, function () use ($a, $lead, $student, &$out): void {
                    $to = $student ?? $lead;

                    if ($to !== null) {
                        $tz = MessagingSettings::timezone((string) $a->company_id);
                        $when = $a->starts_at->setTimezone($tz);
                        $locale = MessagingSettings::defaultLocale((string) $a->company_id);
                        $body = $locale === 'ur'
                            ? 'محترم {student_name}، آپ کی اپائنٹمنٹ {date} کو {time} بجے {institute} میں ہے۔ تبدیلی کے لیے ہمیں اطلاع دیں۔'
                            : 'Dear {student_name}, a reminder of your appointment on {date} at {time} at {institute}. Please tell us if you need to change it.';
                        $rows = $this->messenger->send($to, MessagingSettings::defaultChannels((string) $a->company_id), $body, 'Appointment reminder', $locale,
                            ['date' => $when->format('d-M-Y'), 'time' => $when->format('h:i A'), 'institute' => (string) DB::table('companies')->where('id', $a->company_id)->value('short_name')], 'appt:'.$a->id, $a->created_by, null, false);
                        $out['contacts'] += count(array_filter($rows, fn ($r) => $r['status'] === 'queued'));
                    }

                    DB::table('appointments')->where('id', $a->id)->update(['reminder_sent_at' => now()]);
                });
            }

            if ($a->staff_id !== null && $a->staff_notified_at === null && $a->starts_at->lte($now->addMinutes(max(30, (int) $window)))) {
                Notifier::safely(function () use ($a, $now, &$out): void {
                    $user = User::query()->forCompany((string) $a->company_id)->find($a->staff_id);

                    if ($user !== null) {
                        $mins = max(1, (int) $now->diffInMinutes($a->starts_at));
                        $this->notifier->toUsers([$user], new ImsNotification(
                            level: 'warning', title: ['en' => 'Appointment soon', 'ur' => 'اپائنٹمنٹ قریب ہے'],
                            body: ['en' => $a->contact_name.' in '.$mins.' min', 'ur' => $a->contact_name.' — '.$mins.' منٹ میں'], url: '/crm/appointments?date='.$a->starts_at->toDateString(),
                            companyId: (string) $a->company_id, branchId: (string) $a->branch_id, dedupeKey: 'appt-soon:'.$a->id));
                        $out['staff']++;
                    }
                });
                DB::table('appointments')->where('id', $a->id)->update(['staff_notified_at' => now()]);
            }
        }

        return $out;
    }
}
