<?php

namespace App\Console\Commands;

use App\Models\FeeSchedule;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Log;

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
        Log::info('Fee schedules updated successfully.');
        $this->info('Fee schedules updated successfully.');
    }
}
