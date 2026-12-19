<?php

namespace App\Listeners\Crm;

use App\Events\Students\StudentAdmitted;
use App\Services\Crm\LeadService;

/** StudentAdmitted -> the matching open inquiry (remembered convert click, else same phone / e-mail) becomes "admitted". */
class MarkLeadAdmitted
{
    public function __construct(private readonly LeadService $leads) {}

    public function handle(StudentAdmitted $event): void
    {
        $leadId = null;

        try {
            $leadId = session()->pull('crm.converting_lead');
        } catch (\Throwable) {
            // no session (queue / console): the phone / e-mail match below still works
        }

        try {
            $this->leads->markAdmitted($event->studentId, is_string($leadId) ? $leadId : null);
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
