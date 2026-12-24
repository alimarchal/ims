<?php

namespace App\Services\Online;

use App\Exceptions\RuleViolation;
use App\Models\Crm\Appointment;
use App\Models\Online\OnlineBooking;
use App\Models\Online\OnlineLink;
use App\Services\Audit\AuditLogger;
use App\Services\Calendar\WorkingCalendar;
use App\Services\Messaging\MessagingSettings;
use App\Support\Tenancy\CurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Public appointment booking. Free slots come from the branch's opening hours (setting), the institute calendar (holidays and weekly off
 * days close the day), the minimum notice and the slot capacity minus every scheduled CRM appointment overlapping the slot (staff bookings
 * count too). Booking, rescheduling and cancelling lock the branch row so two visitors can never take the last seat of a slot.
 */
final class BookingService
{
    public function __construct(private readonly CurrentTenant $tenant, private readonly LeadBridge $leads, private readonly OnlineMessages $messages, private readonly AuditLogger $audit) {}

    /** Bookable dates from today (local time) with a free-slot count each. @return list<array{date: string, free: int}> */
    public function dates(string $companyId, string $branchId): array
    {
        $config = OnlineSettings::for($companyId, $branchId);
        $tz = MessagingSettings::timezone($companyId);
        $today = CarbonImmutable::now($tz)->startOfDay();
        $last = $today->addDays(max(1, min(60, (int) $config['days_ahead'])));
        $booked = $this->booked($companyId, $branchId, $today, $last->addDay(), null);
        $out = [];

        for ($d = $today; $d->lte($last); $d = $d->addDay()) {
            $free = array_sum(array_column($this->slotsFor($companyId, $branchId, $d->toDateString(), $config, $booked), 'free'));
            $out[] = ['date' => $d->toDateString(), 'free' => $free];
        }

        return $out;
    }

    /** Free slots of one local date. @return list<array{time: string, free: int}> */
    public function slots(string $companyId, string $branchId, string $date, ?string $exceptAppointment = null): array
    {
        $config = OnlineSettings::for($companyId, $branchId);
        $tz = MessagingSettings::timezone($companyId);
        $day = CarbonImmutable::parse($date, $tz)->startOfDay();

        return $this->slotsFor($companyId, $branchId, $date, $config, $this->booked($companyId, $branchId, $day, $day->addDay(), $exceptAppointment));
    }

    /**
     * @param  array<string, mixed>  $d  purpose, date, time, name, mobile, whatsapp_opt_in, locale
     * @param  array<string, string>  $utm
     * @return array{0: OnlineBooking, 1: bool}
     */
    public function book(OnlineLink $link, string $branchId, array $d, string $nonce, array $utm, ?string $ipHash): array
    {
        $companyId = (string) $link->company_id;
        $config = OnlineSettings::for($companyId, $branchId);

        if (! in_array($d['purpose'], (array) $config['purposes'], true)) {
            throw RuleViolation::because('online_purpose', __('Please choose what the visit is for.'));
        }

        [$booking, $created] = $this->tenant->runAs($companyId, $branchId, fn () => DB::transaction(function () use ($link, $branchId, $d, $nonce, $utm, $ipHash, $config, $companyId) {
            DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', ['online-book|'.$companyId.'|'.$nonce]);

            $existing = OnlineBooking::query()->withoutGlobalScopes()->where('company_id', $companyId)->where('idempotency_key', $nonce)->first();
            if ($existing !== null) {
                return [$existing, false];
            }

            DB::table('branches')->where('id', $branchId)->lockForUpdate()->first(['id']);
            $start = $this->assertFree($companyId, $branchId, (string) $d['date'], (string) $d['time'], $config, null);

            $today = OnlineBooking::query()->where('branch_id', $branchId)->where('created_at', '>=', now()->startOfDay())->count();
            if ($today >= (int) $config['daily_bookings']) {
                throw RuleViolation::because('online_daily_limit', __('We cannot take more online bookings today. Please call us.'));
            }

            $open = OnlineBooking::query()->where('branch_id', $branchId)->where('mobile', $d['mobile'])->whereNull('cancelled_at')
                ->whereHas('appointment', fn ($q) => $q->where('status', 'scheduled')->where('starts_at', '>', now()))->count();
            if ($open >= 2) {
                throw RuleViolation::because('online_booking_limit', __('This number already has upcoming visits. Use the link in your message to change one.'));
            }

            $id = (string) Str::uuid7();
            $reference = RegistrationService::uniqueReference('B', 'online_bookings', $companyId);
            $lead = $this->leads->upsert($branchId, $d['name'], $d['mobile'], null, (bool) ($d['whatsapp_opt_in'] ?? false), $link, [], 'Online booking '.$reference.' ('.$d['purpose'].')');

            $a = new Appointment;
            $a->forceFill([
                'id' => (string) Str::uuid7(), 'branch_id' => $branchId, 'kind' => OnlineBooking::KIND[$d['purpose']], 'contact_name' => $d['name'], 'contact_phone' => $d['mobile'],
                'lead_id' => $lead->id, 'starts_at' => $start, 'duration_minutes' => (int) $config['slot_minutes'], 'status' => 'scheduled',
                'notes' => mb_substr('Online booking '.$reference.' · '.str_replace('_', ' ', $d['purpose']), 0, 500),
                'remind_before_minutes' => $config['remind_before_minutes'] ? (int) $config['remind_before_minutes'] : null, 'created_by' => null,
            ])->save();

            if (in_array($lead->status, ['new', 'contacted'], true)) {
                $lead->forceFill(['status' => 'appointment'])->save();
            }

            $b = new OnlineBooking;
            $b->forceFill([
                'id' => $id, 'branch_id' => $branchId, 'link_id' => $link->id, 'appointment_id' => $a->id, 'lead_id' => $lead->id, 'reference' => $reference,
                'token_hash' => OnlineTokens::hash(OnlineTokens::forRow('book', $id)), 'purpose' => $d['purpose'], 'name' => $d['name'], 'mobile' => $d['mobile'],
                'whatsapp_opt_in' => (bool) ($d['whatsapp_opt_in'] ?? false), 'locale' => ($d['locale'] ?? 'en') === 'ur' ? 'ur' : 'en', 'idempotency_key' => $nonce,
                'channel' => $link->channel, 'utm' => $utm, 'ip_hash' => $ipHash,
            ])->save();

            DB::table('online_links')->where('id', $link->id)->increment('submissions');
            $this->audit->log('online.booking_created', $b, ['reference' => $reference, 'starts_at' => $start->toIso8601String()], null, $companyId);

            return [$b, true];
        }));

        if ($created) {
            $start = $this->tenant->runAs($companyId, $branchId, fn () => Appointment::query()->whereKey($booking->appointment_id)->value('starts_at'));
            $this->messages->toApplicant('booked', $booking->lead_id, $companyId, $branchId, $booking->locale,
                ['reference' => $booking->reference, 'link' => OnlineTokens::manageUrl($booking->id)] + OnlineMessages::when(CarbonImmutable::parse($start), $companyId), 'book:'.$booking->id);
            $this->messages->toStaff($companyId, $branchId, 'New online booking', 'نئی آن لائن بکنگ', $booking->name.' · '.$booking->reference, '/crm/appointments', 'online-book:'.$booking->id);
        }

        return [$booking, $created];
    }

    public function reschedule(OnlineBooking $booking, string $date, string $time): OnlineBooking
    {
        $companyId = (string) $booking->company_id;
        $branchId = (string) $booking->branch_id;
        $config = OnlineSettings::for($companyId, $branchId);

        $start = $this->tenant->runAs($companyId, $branchId, fn () => DB::transaction(function () use ($booking, $date, $time, $config, $companyId, $branchId) {
            DB::table('branches')->where('id', $branchId)->lockForUpdate()->first(['id']);
            $b = OnlineBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $a = Appointment::query()->lockForUpdate()->findOrFail($b->appointment_id);
            $this->assertChangeable($b, $a);

            if ($b->reschedules >= 3) {
                throw RuleViolation::because('online_reschedule_limit', __('This visit was already moved 3 times. Please call us.'));
            }

            $start = $this->assertFree($companyId, $branchId, $date, $time, $config, $a->id);
            $a->forceFill(['starts_at' => $start, 'reminder_sent_at' => null, 'staff_notified_at' => null])->save();
            $b->forceFill(['reschedules' => $b->reschedules + 1])->save();
            $this->audit->log('online.booking_rescheduled', $b, ['starts_at' => $start->toIso8601String()], null, $companyId);

            return $start;
        }));

        $this->messages->toApplicant('rescheduled', $booking->lead_id, $companyId, $branchId, $booking->locale,
            ['reference' => $booking->reference, 'link' => OnlineTokens::manageUrl($booking->id)] + OnlineMessages::when($start, $companyId), 'book-move:'.$booking->id.':'.$start->getTimestamp());

        return $booking->refresh();
    }

    public function cancel(OnlineBooking $booking): void
    {
        $companyId = (string) $booking->company_id;
        $branchId = (string) $booking->branch_id;

        $this->tenant->runAs($companyId, $branchId, fn () => DB::transaction(function () use ($booking, $companyId) {
            $b = OnlineBooking::query()->lockForUpdate()->findOrFail($booking->id);
            $a = Appointment::query()->lockForUpdate()->findOrFail($b->appointment_id);
            $this->assertChangeable($b, $a);
            $a->forceFill(['status' => 'cancelled'])->save();
            $b->forceFill(['cancelled_at' => now()])->save();
            $this->audit->log('online.booking_cancelled', $b, ['reference' => $b->reference], null, $companyId);
        }));

        $this->messages->toApplicant('cancelled', $booking->lead_id, $companyId, $branchId, $booking->locale, ['reference' => $booking->reference], 'book-cancel:'.$booking->id);
    }

    private function assertChangeable(OnlineBooking $b, Appointment $a): void
    {
        if ($b->cancelled_at !== null || $a->status !== 'scheduled' || $a->starts_at->isPast()) {
            throw RuleViolation::because('online_booking_closed', __('This visit can no longer be changed. Please call us.'));
        }
    }

    /** @param array<string, mixed> $config */
    private function assertFree(string $companyId, string $branchId, string $date, string $time, array $config, ?string $exceptAppointment): CarbonImmutable
    {
        $slot = collect($this->slots($companyId, $branchId, $date, $exceptAppointment))->firstWhere('time', $time);

        if ($slot === null || $slot['free'] < 1) {
            throw RuleViolation::because('online_slot_taken', __('Sorry, this time was just taken. Please choose another time.'));
        }

        return CarbonImmutable::parse($date.' '.$time, MessagingSettings::timezone($companyId))->setTimezone(config('app.timezone'));
    }

    /**
     * Scheduled appointments of the branch in [from, to) as [start, end] unix timestamps.
     *
     * @return list<array{0: int, 1: int}>
     */
    private function booked(string $companyId, string $branchId, CarbonImmutable $from, CarbonImmutable $to, ?string $except): array
    {
        return DB::table('appointments')->where('company_id', $companyId)->where('branch_id', $branchId)->where('status', 'scheduled')
            ->where('starts_at', '<', $to->setTimezone(config('app.timezone')))->where('starts_at', '>=', $from->setTimezone(config('app.timezone'))->subHours(10))
            ->when($except, fn ($q) => $q->where('id', '!=', $except))
            ->get(['starts_at', 'duration_minutes'])
            ->map(function ($r) {
                $s = CarbonImmutable::parse($r->starts_at)->getTimestamp();

                return [$s, $s + (int) $r->duration_minutes * 60];
            })->all();
    }

    /**
     * @param  array<string, mixed>  $config
     * @param  list<array{0: int, 1: int}>  $booked
     * @return list<array{time: string, free: int}>
     */
    private function slotsFor(string $companyId, string $branchId, string $date, array $config, array $booked): array
    {
        $tz = MessagingSettings::timezone($companyId);
        $day = CarbonImmutable::parse($date, $tz)->startOfDay();
        $now = CarbonImmutable::now($tz);

        if ($day->lt($now->startOfDay()) || $day->gt($now->startOfDay()->addDays((int) $config['days_ahead']))) {
            return [];
        }

        if (! WorkingCalendar::for($companyId, $branchId)->isWorkingDay($day)) {
            return [];
        }

        $hours = $config['hours'][(string) $day->dayOfWeek] ?? null;
        if (! is_array($hours) || count($hours) !== 2) {
            return [];
        }

        $step = max(10, min(240, (int) $config['slot_minutes']));
        $capacity = max(1, min(50, (int) $config['slot_capacity']));
        $earliest = $now->addHours(max(0, (int) $config['min_notice_hours']));
        $open = CarbonImmutable::parse($date.' '.$hours[0], $tz);
        $close = CarbonImmutable::parse($date.' '.$hours[1], $tz);
        $out = [];

        for ($s = $open; $s->addMinutes($step)->lte($close); $s = $s->addMinutes($step)) {
            if ($s->lt($earliest)) {
                continue;
            }
            $a = $s->getTimestamp();
            $b = $a + $step * 60;
            $taken = count(array_filter($booked, fn ($x) => $x[0] < $b && $x[1] > $a));
            $out[] = ['time' => $s->format('H:i'), 'free' => max(0, $capacity - $taken)];
        }

        return $out;
    }
}
