<?php

namespace App\Services\Catalog;

use App\Models\Academic\Program;
use App\Services\Audit\AuditLogger;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Ordered course list of a program. A whole reorder is one transaction. */
class ProgramCourseService
{
    public function __construct(private readonly AuditLogger $audit) {}

    /** @param list<string> $courseIds in the wanted order (course uuids, already validated to belong to the company) */
    public function sync(Program $program, array $courseIds): void
    {
        $courseIds = array_values(array_unique($courseIds));

        DB::transaction(function () use ($program, $courseIds) {
            DB::table('programs')->where('id', $program->getKey())->lockForUpdate()->first();
            $existing = DB::table('program_courses')->where('program_id', $program->getKey())->pluck('id', 'course_id');

            $removed = $existing->keys()->diff($courseIds);
            if ($removed->isNotEmpty()) {
                DB::table('program_courses')->where('program_id', $program->getKey())->whereIn('course_id', $removed->all())->delete();
            }

            // out of the way first: MariaDB/MySQL check the (program, sequence) key row by row, not at commit
            DB::table('program_courses')->where('program_id', $program->getKey())->increment('sequence', 1000);
            $now = now();
            foreach ($courseIds as $i => $courseId) {
                $sequence = $i + 1;
                if ($existing->has($courseId)) {
                    DB::table('program_courses')->where('id', $existing[$courseId])->update(['sequence' => $sequence, 'updated_at' => $now]);
                } else {
                    DB::table('program_courses')->insert(['id' => (string) Str::uuid7(), 'company_id' => $program->company_id, 'program_id' => $program->getKey(),
                        'course_id' => $courseId, 'sequence' => $sequence, 'created_at' => $now, 'updated_at' => $now]);
                }
            }

            $this->audit->log('program.courses_changed', $program, ['courses' => $courseIds]);
        });
    }
}
