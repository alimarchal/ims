<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Until now a run of consecutive hours had slot_ids NULL and its hours were worked out from the slots active at that moment, so
// switching a slot off or adding one in between moved the booked hours. Every run with a seat now stores its hours. The list written
// here is what the program showed until today: slot_id, then the next active slots of the branch (sort, start time), slot_count in all.
// Where the day has fewer slots left than slot_count, slot_count becomes the number of hours the run really has.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
UPDATE enrollment_items ei
SET slot_ids = h.ids, slot_count = jsonb_array_length(h.ids)
FROM (
    SELECT i.id, jsonb_agg(s.id::text ORDER BY s.rn) AS ids
    FROM enrollment_items i
    JOIN time_slots f ON f.id = i.slot_id
    CROSS JOIN LATERAL (
        SELECT t.id, row_number() OVER (ORDER BY (t.id = f.id) DESC, t.sort, t.starts_at) AS rn
        FROM time_slots t
        WHERE t.branch_id = f.branch_id AND (t.id = f.id OR (t.is_active AND (t.sort, t.starts_at) > (f.sort, f.starts_at)))
    ) s
    WHERE i.slot_ids IS NULL AND s.rn <= i.slot_count
    GROUP BY i.id
) h
WHERE h.id = ei.id;
SQL);
    }

    /** Nothing to undo: the older code reads stored hours as well, and emptying the lists would make the hours float again. */
    public function down(): void {}
};
