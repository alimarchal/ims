<?php

namespace App\Listeners\Messaging;

use App\Events\Certificates\CertificateIssued;
use App\Models\Certificate\CertificateIssue;
use App\Services\Messaging\Messenger;
use App\Support\Tenancy\CurrentTenant;

/** CertificateIssued -> "certificate ready" with the public verification link /c/{code}. */
class SendCertificateReadyMessage
{
    public function __construct(private readonly Messenger $messenger, private readonly CurrentTenant $tenant) {}

    public function handle(CertificateIssued $event): void
    {
        try {
            $this->tenant->runAs($event->companyId, null, function () use ($event): void {
                $issue = CertificateIssue::query()->with(['enrollment.student', 'enrollment.program'])->find($event->issueId);
                $student = $issue?->enrollment?->student;

                if ($issue === null || $student === null) {
                    return;
                }

                $this->messenger->queue('certificate_ready', $student, [
                    'course' => $issue->enrollment->program?->name ?? '', 'certificate_link' => url('/c/'.$issue->verify_code),
                    '_dedupe' => 'certificate_ready:'.$issue->id, '_extra' => ['certificate_issue_id' => $issue->id],
                ]);
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
