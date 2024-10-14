<?php

namespace App\Console\Commands;

use App\Mail\WeeklyFeeSchedule;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

class SendWeeklyFeeSchedule extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:send-weekly-fee-schedule';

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
        $statusTypes = [2];

        $start_date = Carbon::parse('2024-09-01');
        $end_date = now()->addWeeks(2);
        $statusList = "'" . implode("', '", $statusTypes) . "'";


        $latestStatusSubquery = DB::table('student_status_histories as ssh_latest')
            ->select('ssh_latest.student_id', DB::raw('MAX(ssh_latest.created_at) as latest_time'))
            ->groupBy('ssh_latest.student_id');

        $students_data = DB::table('students as s')
            ->joinSub($latestStatusSubquery, 'latest_status', function ($join) {
                $join->on('latest_status.student_id', '=', 's.id');
            })
            ->join('student_status_histories as ssh', function ($join) {
                $join->on('ssh.student_id', '=', 's.id')
                    ->on('ssh.created_at', '=', 'latest_status.latest_time');
            })
            ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
            ->join('fee_schedules as fs', 'fs.student_id', '=', 's.id')
            ->whereBetween('fs.course_start_date', [$start_date->format('Y-m-d'), $end_date->format('Y-m-d')])
            ->where('fs.status', "Un-Paid")
            ->whereNull('fs.deleted_at')
            ->whereIn('ssh.status_id', $statusTypes)
            ->select(
                's.id',
                DB::raw("CONCAT(s.firstname, ' ', s.lastname) AS name"),
                's.gender',
                'ssh.status_id',
                'sts.name AS student_status',
                'fs.*'
            )
            ->orderBy('issue_date', 'asc')
            ->get();


//        Mail::to('fareehapervaiz130@gmail.com')
//            ->cc('kh.marchal@gmail.com') // Add the BCC recipient here
//            ->send(new WeeklyFeeSchedule($students_data));

        Mail::to('salahuddin_shah@hotmail.com')
            ->cc('mooncreations@gmail.com') // Add the CC recipient here
            ->cc('fareehapervaiz130@gmail.com') // Add the CC recipient here
            ->bcc('kh.marchal@gmail.com') // Add the BCC recipient here
            ->send(new WeeklyFeeSchedule($students_data));
    }
}
