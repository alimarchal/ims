<?php

namespace App\Console\Commands;

use App\Models\FeeSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\DB;

class UpdateFeeSchedules extends Command
{
    /**
     * The name and signature of the console command.
     *
     * @var string
     */
    protected $signature = 'app:update-fee-schedules';

    /**
     * The console command description.
     *
     * @var string
     */
    protected $description = 'Update fee schedules with null teacher_id';

    /**
     * Execute the console command.
     */
    public function handle()
    {
        FeeSchedule::whereNotNull('teacher_id')->whereIn('course_id', [1, 14, 15])->update(['teacher_id' => null]);
        
        //  $latestStatusSubquery = DB::table('student_status_histories as ssh_latest')
        //     ->select('ssh_latest.student_id', DB::raw('MAX(ssh_latest.created_at) as latest_time'))
        //     ->groupBy('ssh_latest.student_id');


        // $sd = DB::table('students as s')
        //     ->joinSub($latestStatusSubquery, 'latest_status', function ($join) {
        //         $join->on('latest_status.student_id', '=', 's.id');
        //     })
        //     ->join('student_status_histories as ssh', function ($join) {
        //         $join->on('ssh.student_id', '=', 's.id')
        //             ->on('ssh.created_at', '=', 'latest_status.latest_time');
        //     })
        //     ->join('statuses as sts', 'sts.id', '=', 'ssh.status_id')
        //     ->whereIn('ssh.status_id', [19])
        //     ->select(
        //         's.id',
        //         DB::raw("CONCAT(s.firstname, ' ', s.lastname) AS NAME"),
        //         's.gender',
        //         'ssh.status_id',
        //         'sts.name AS student_status',
        //     )
        //     ->get();


        // $freez_student_ids = $sd->pluck('id')->toArray();

        // foreach (FeeSchedule::whereIn('student_id',$freez_student_ids)->where('status','Un-Paid')->get() as $schedule) {
        //     $schedule->delete();
        // }
        
        
        
        
        Log::info('Fee schedules updated successfully and FeeSchedule Deleted of Freez Students.');
        $this->info('Fee schedules updated successfully.');
    }
}
