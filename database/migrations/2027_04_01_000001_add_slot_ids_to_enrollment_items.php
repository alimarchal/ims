<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// The daily hours a student chose may be non-consecutive (09:00 + 11:00 + 12:00). slot_ids lists every booked time slot in
// teaching order; slot_id stays the first one and slot_count their number. NULL = the classic rule, `slot_count` consecutive
// slots from slot_id, so existing rows keep their meaning untouched. Read both forms through App\Services\Enrollment\ItemSlots.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollment_items ADD COLUMN slot_ids jsonb;
ALTER TABLE enrollment_items ADD CONSTRAINT enrollment_items_slot_ids_chk CHECK (
    CASE WHEN slot_ids IS NULL THEN true
         WHEN slot_id IS NULL OR jsonb_typeof(slot_ids) <> 'array' THEN false
         ELSE jsonb_array_length(slot_ids) = slot_count AND slot_ids ->> 0 = slot_id::text END
);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE enrollment_items DROP CONSTRAINT IF EXISTS enrollment_items_slot_ids_chk;
ALTER TABLE enrollment_items DROP COLUMN IF EXISTS slot_ids;
SQL);
    }
};
