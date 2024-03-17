<?php

namespace Database\Seeders;

use Carbon\Carbon;
use DB;
use Faker\Factory as Faker;
use Illuminate\Database\Console\Seeds\WithoutModelEvents;
use Illuminate\Database\Seeder;

class InstituteClassTimeSeeder extends Seeder
{
    /**
     * Run the database seeds.
     */
    public function run(): void
    {
        //
        $faker = Faker::create();
        // Starting time
        $startTime = Carbon::createFromTime(9, 0, 0);

        // Ending time for loop condition
        $endTime = Carbon::createFromTime(19, 59, 59);

        while ($startTime->lessThanOrEqualTo($endTime)) {
            DB::table('institute_class_times')->insert([
                'branch_id' => 1,
                'institute_class_id' => 1,
                'start_time' => $startTime->toDateTimeString(),
                // End time is 59 minutes and 59 seconds after start time
                'end_time' => $startTime->copy()->addHours(1)->subSecond()->toDateTimeString(),
                'created_by_id' => null, // As requested
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Increment start time by 1 hour for next iteration
            $startTime->addHour();
        }


        $faker = Faker::create();
        // Starting time
        $startTime = Carbon::createFromTime(9, 0, 0);

        // Ending time for loop condition
        $endTime = Carbon::createFromTime(19, 59, 59);

        while ($startTime->lessThanOrEqualTo($endTime)) {
            DB::table('institute_class_times')->insert([
                'branch_id' => 1,
                'institute_class_id' => 2,
                'start_time' => $startTime->toDateTimeString(),
                // End time is 59 minutes and 59 seconds after start time
                'end_time' => $startTime->copy()->addHours(1)->subSecond()->toDateTimeString(),
                'created_by_id' => null, // As requested
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Increment start time by 1 hour for next iteration
            $startTime->addHour();
        }



        $faker = Faker::create();
        // Starting time
        $startTime = Carbon::createFromTime(9, 0, 0);

        // Ending time for loop condition
        $endTime = Carbon::createFromTime(19, 59, 59);

        while ($startTime->lessThanOrEqualTo($endTime)) {
            DB::table('institute_class_times')->insert([
                'branch_id' => 1,
                'institute_class_id' => 3,
                'start_time' => $startTime->toDateTimeString(),
                // End time is 59 minutes and 59 seconds after start time
                'end_time' => $startTime->copy()->addHours(1)->subSecond()->toDateTimeString(),
                'created_by_id' => null, // As requested
                'created_at' => now(),
                'updated_at' => now(),
            ]);

            // Increment start time by 1 hour for next iteration
            $startTime->addHour();
        }
    }

}
