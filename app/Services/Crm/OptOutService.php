<?php

namespace App\Services\Crm;

use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/**
 * STOP handling for people outside the student tables. `handleInbound()` is the hook the messaging webhook calls (see docs/design/requests/crm-to-messaging.md);
 * staff can also press "Opted out" on a contact or inquiry. Opting out blocks every channel until somebody records a fresh consent.
 */
final class OptOutService
{
    public function __construct(private readonly CurrentTenant $tenant) {}

    /** Mark every lead / contact with this phone as opted out. @return int rows changed */
    public function optOutPhone(string $e164): int
    {
        return $this->tenant->withoutTenancy(fn () => DB::transaction(function () use ($e164): int {
            $n = DB::table('marketing_contacts')->where('phone', $e164)->whereNull('opted_out_at')->update(['opted_out_at' => now(), 'updated_at' => now()]);

            return $n + DB::table('leads')->where('phone', $e164)->whereNull('opted_out_at')->update(['opted_out_at' => now(), 'updated_at' => now()]);
        }));
    }

    /** START: lift the opt-out for this phone (the person asked to hear from us again). */
    public function optInPhone(string $e164): int
    {
        return $this->tenant->withoutTenancy(fn () => DB::transaction(function () use ($e164): int {
            $n = DB::table('marketing_contacts')->where('phone', $e164)->whereNotNull('opted_out_at')->update(['opted_out_at' => null, 'whatsapp_consent' => true, 'sms_consent' => true, 'consent_at' => now(), 'consent_source' => 'reply START', 'updated_at' => now()]);

            return $n + DB::table('leads')->where('phone', $e164)->whereNotNull('opted_out_at')->update(['opted_out_at' => null, 'consent_whatsapp' => true, 'consent_sms' => true, 'consent_at' => now(), 'updated_at' => now()]);
        }));
    }

    /** Inbound text from a phone: STOP-like words opt out, START-like words opt in. @return 'out'|'in'|null */
    public function handleInbound(string $fromPhone, string $text): ?string
    {
        $norm = mb_strtoupper(trim((string) preg_replace('/[^\p{L}\p{N}\s]/u', '', $text)));
        $e164 = Phone::normalize(str_starts_with($fromPhone, '+') ? $fromPhone : '+'.$fromPhone);

        if ($e164 === null || $norm === '') {
            return null;
        }

        if (in_array($norm, array_map('mb_strtoupper', (array) config('messaging.whatsapp.opt_out_keywords')), true)) {
            $this->optOutPhone($e164);

            return 'out';
        }

        if (in_array($norm, array_map('mb_strtoupper', (array) config('messaging.whatsapp.opt_in_keywords')), true)) {
            $this->optInPhone($e164);

            return 'in';
        }

        return null;
    }
}
