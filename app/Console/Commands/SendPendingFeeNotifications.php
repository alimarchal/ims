<?php

namespace App\Console\Commands;

use App\Mail\PendingFeeNotification;
use App\Models\FeeSchedule;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

class SendPendingFeeNotifications extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-pending-fee-notifications';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Command description';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        // Retrieve FeeSchedules for today where send_mail_student is 0
        $fee_schedules = FeeSchedule::whereDate('issue_date', Carbon::today())
            ->where('send_mail_student', 0)
            ->whereHas('student.latestStatusHistory', function ($query) {
                $query->where('status_id', 2);
            })
            ->with(['student.latestStatusHistory'])
            ->get()
            ->take(2);

        foreach ($fee_schedules as $fs) {
            if (!empty($fs->student->email))
            {
                Mail::to($fs->student->email)->send(new PendingFeeNotification($fs));

                // Mark the student as notified
                $fs->send_mail_student = true;
                $fs->save();
            }
        }

        $this->info('Pending fee notifications sent successfully.');
    }
}
