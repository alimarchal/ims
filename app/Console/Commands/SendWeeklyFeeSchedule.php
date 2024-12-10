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

        $start_date = Carbon::now();
        $end_date = now()->addWeeks(1);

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
            ->leftJoin('courses as c', 'c.id', '=', 'fs.course_id')
            ->leftJoin('users as u', 'u.id', '=', 'fs.teacher_id')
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
                'fs.course_start_time',
                'fs.course_end_time',
                'fs.issue_date',
                'fs.due_date',
                'fs.fee_amount',
                'fs.fee_amount_after_due_date',
                'fs.status',
                'c.name as course_name',
                'u.name as teacher_name'
            )
            ->orderBy('fs.issue_date', 'asc')
            ->get();

        $processed_data = [];
        $total_fee_amount = 0;
        $total_fee_amount_after_due = 0;

        foreach ($students_data as $item) {
            $fee_amount = $item->fee_amount;
            $fee_amount_after_due = $item->fee_amount_after_due_date;

            $total_fee_amount += $fee_amount;
            $total_fee_amount_after_due += $fee_amount_after_due;

            $processed_data[] = [
                'student_id' => $item->id,
                'name' => $item->name,
                'time' => Carbon::parse($item->course_start_time)->format('h-') . Carbon::parse($item->course_end_time)->format('ha'),
                'course_name' => $item->course_name,
                'teacher_name' => !empty($item->teacher_name) ? $item->teacher_name : 'Office',
                'issue_date' => Carbon::parse($item->issue_date)->format('d/M/y'),
                'due_date' => Carbon::parse($item->due_date)->format('d/M/y'),
                'fee_amount' => number_format($fee_amount, 2),
                'fee_amount_after_due_date' => number_format($fee_amount_after_due, 2),
                'status' => $item->status,
                'student_status' => $item->student_status,
                'issue_date_highlight' => Carbon::parse($item->issue_date)->lt(Carbon::now()),
            ];
        }

        // Format totals
        $total_fee_amount_formatted = number_format($total_fee_amount, 2);
        $total_fee_amount_after_due_formatted = number_format($total_fee_amount_after_due, 2);


        Mail::to('kh.marchal@gmail.com')
//            ->cc('mooncreations@gmail.com') // Add the CC recipient here
//            ->cc('fareehapervaiz130@gmail.com') // Add the CC recipient here
//            ->bcc('kh.marchal@gmail.com') // Add the BCC recipient here
            ->send(new WeeklyFeeSchedule($processed_data, $total_fee_amount_formatted, $total_fee_amount_after_due_formatted));
    }
}
