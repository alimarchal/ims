<?php

namespace App\Console\Commands\Crm;

use App\Services\Crm\AppointmentReminders;
use Illuminate\Console\Command;

class AppointmentRemindersCommand extends Command
{
    protected $signature = 'ims:crm:appointment-reminders';

    protected $description = 'Queue reminders for upcoming appointments (contact message + staff notification).';

    public function handle(AppointmentReminders $reminders): int
    {
        $r = $reminders->run();
        $this->info("contacts: {$r['contacts']}, staff: {$r['staff']}");

        return self::SUCCESS;
    }
}
