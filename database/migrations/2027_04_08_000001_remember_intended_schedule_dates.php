<?php

use App\Services\Enrollment\ScheduleIntent;
use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// What a schedule was meant to be, apart from the days the institute happens to be closed. Every date can then be worked out again from the
// calendar, so removing a holiday gives exactly the dates from before it was added (App\Services\Enrollment\CalendarReschedule).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
-- planned_from: the run does not start before this day; NULL = it follows the run before it. length: agreed at enrolment.
ALTER TABLE enrollment_items
    ADD COLUMN planned_from date,
    ADD COLUMN length_value smallint CHECK (length_value > 0),
    ADD COLUMN length_unit varchar(6) CHECK (length_unit IN ('days', 'weeks', 'months')),
    ADD CONSTRAINT enrollment_items_length_chk CHECK ((length_value IS NULL) = (length_unit IS NULL));
-- due_anchor: a due date of its own (admission fee, date set by hand); NULL = due_offset days after the start of its first course (closing fee:
-- after the last class). due_offset NULL = the calendar never moves this invoice.
-- due_late_since: the fee was already late since this day when a closed day entered afterwards moved its due date.
ALTER TABLE invoices
    ADD COLUMN due_anchor date,
    ADD COLUMN due_offset smallint DEFAULT 0,
    ADD COLUMN due_late_since date;
SQL);
        ScheduleIntent::fill();
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollment_items DROP COLUMN planned_from, DROP COLUMN length_value, DROP COLUMN length_unit;
ALTER TABLE invoices DROP COLUMN due_anchor, DROP COLUMN due_offset, DROP COLUMN due_late_since;
SQL);
    }
};
