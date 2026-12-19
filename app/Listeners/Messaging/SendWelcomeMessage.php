<?php

namespace App\Listeners\Messaging;

use App\Events\Students\StudentAdmitted;
use App\Models\Student\Student;
use App\Services\Messaging\Messenger;
use App\Services\Messaging\RuleDefaults;
use App\Support\Tenancy\CurrentTenant;

/** StudentAdmitted -> welcome message (channels: company defaults, per opt-in). */
class SendWelcomeMessage
{
    public function __construct(private readonly Messenger $messenger, private readonly CurrentTenant $tenant) {}

    public function handle(StudentAdmitted $event): void
    {
        try {
            RuleDefaults::ensure($event->companyId);

            $this->tenant->runAs($event->companyId, null, function () use ($event): void {
                $student = Student::query()->find($event->studentId);

                if ($student !== null) {
                    $this->messenger->queue('admission_welcome', $student, ['_dedupe' => 'welcome:'.$student->id]);
                }
            });
        } catch (\Throwable $e) {
            report($e);
        }
    }
}
