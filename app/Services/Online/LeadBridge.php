<?php

namespace App\Services\Online;

use App\Models\Crm\Lead;
use App\Models\Online\OnlineLink;
use App\Services\Crm\LeadService;
use Illuminate\Support\Str;

/**
 * Online forms feed the CRM: an open inquiry with the same mobile in the branch is reused (no duplicate inquiries), otherwise one is created
 * with source website / facebook / whatsapp / instagram / campaign. A fresh "yes, message me" tick switches consent on; it never switches it off.
 * Must run inside CurrentTenant::runAs(company, branch) and a DB transaction.
 */
final class LeadBridge
{
    public function __construct(private readonly LeadService $leads) {}

    /** @param  list<string>  $programIds */
    public function upsert(string $branchId, string $name, string $mobile, ?string $email, bool $consent, ?OnlineLink $link, array $programIds, string $note, ?string $preferredTime = null): Lead
    {
        $lead = Lead::query()->where('branch_id', $branchId)->whereIn('status', Lead::OPEN)
            ->where(fn ($q) => $q->where('phone', $mobile)->orWhere('phone2', $mobile))->orderByDesc('created_at')->lockForUpdate()->first();

        if ($lead === null) {
            $lead = new Lead;
            $lead->forceFill([
                'id' => (string) Str::uuid7(), 'branch_id' => $branchId, 'name' => mb_substr($name, 0, 120), 'phone' => $mobile, 'email' => $email,
                'source' => self::source($link), 'status' => 'new', 'preferred_time' => $preferredTime !== null ? mb_substr($preferredTime, 0, 120) : null,
                'notes' => mb_substr($note, 0, 2000), 'created_by' => null,
            ]);
            $created = true;
        } else {
            $created = false;
            if ($lead->email === null && $email !== null) {
                $lead->email = $email;
            }
        }

        if ($consent && $lead->opted_out_at === null) {
            $lead->forceFill(['consent_whatsapp' => true, 'consent_sms' => true, 'consent_email' => $lead->email !== null, 'consent_at' => now()]);
        }

        $lead->save();

        if ($programIds !== []) {
            $lead->programs()->syncWithoutDetaching(array_fill_keys($programIds, ['company_id' => (string) $lead->company_id]));
        }

        $this->leads->log($lead, $created ? 'created' : 'note', $note, null);

        return $lead;
    }

    public static function source(?OnlineLink $link): string
    {
        return match ($link?->channel) {
            'facebook' => 'facebook', 'whatsapp' => 'whatsapp', 'instagram' => 'instagram', 'website', null => 'website', default => 'campaign',
        };
    }
}
