<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Technical / vocational catalogue support (owner requirement, Dec 2026):
//  * more course/program categories (design, programming, office, vocational) next to computer / language / exam_prep / other;
//  * typed rooms (computer lab, design lab, English classroom, workshop, seminar hall) + equipment notes;
//  * optional rule "course category X may only use these room kinds" (no rows for a category = no restriction);
//  * NVQF level, software/version label and a DEMO flag on courses and programs (the seeder marks its sample rows).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE courses  DROP CONSTRAINT courses_category_check;
ALTER TABLE programs DROP CONSTRAINT programs_category_check;
ALTER TABLE courses  ALTER COLUMN category TYPE varchar(16);
ALTER TABLE programs ALTER COLUMN category TYPE varchar(16);
ALTER TABLE courses  ADD CONSTRAINT courses_category_check  CHECK (category IN ('computer','design','programming','office','language','exam_prep','vocational','other'));
ALTER TABLE programs ADD CONSTRAINT programs_category_check CHECK (category IN ('computer','design','programming','office','language','exam_prep','vocational','other'));

ALTER TABLE rooms DROP CONSTRAINT rooms_kind_check;
ALTER TABLE rooms ALTER COLUMN kind TYPE varchar(16);
ALTER TABLE rooms ADD CONSTRAINT rooms_kind_check CHECK (kind IN ('lab','classroom','computer_lab','design_lab','english_room','workshop','seminar'));
ALTER TABLE rooms ADD COLUMN equipment_notes varchar(500);

ALTER TABLE courses DROP CONSTRAINT courses_room_kind_check;
ALTER TABLE courses ALTER COLUMN room_kind TYPE varchar(16);
ALTER TABLE courses ADD CONSTRAINT courses_room_kind_check CHECK (room_kind IN ('lab','classroom','computer_lab','design_lab','english_room','workshop','seminar'));

ALTER TABLE courses
    ADD COLUMN nvqf_level       smallint CHECK (nvqf_level BETWEEN 1 AND 8),
    ADD COLUMN software_version varchar(80),
    ADD COLUMN is_demo          boolean NOT NULL DEFAULT false;
ALTER TABLE programs
    ADD COLUMN nvqf_level smallint CHECK (nvqf_level BETWEEN 1 AND 8),
    ADD COLUMN note       varchar(255),
    ADD COLUMN is_demo    boolean NOT NULL DEFAULT false;

CREATE TABLE category_room_rules (
    id          uuid PRIMARY KEY,
    company_id  uuid        NOT NULL REFERENCES companies (id),
    category    varchar(16) NOT NULL CHECK (category IN ('computer','design','programming','office','language','exam_prep','vocational','other')),
    room_kind   varchar(16) NOT NULL CHECK (room_kind IN ('lab','classroom','computer_lab','design_lab','english_room','workshop','seminar')),
    created_at  timestamptz NOT NULL DEFAULT now(),
    updated_at  timestamptz NOT NULL DEFAULT now(),
    CONSTRAINT category_room_rules_uq UNIQUE (company_id, category, room_kind)
);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
DROP TABLE IF EXISTS category_room_rules;
ALTER TABLE programs DROP COLUMN IF EXISTS is_demo, DROP COLUMN IF EXISTS note, DROP COLUMN IF EXISTS nvqf_level;
ALTER TABLE courses DROP COLUMN IF EXISTS is_demo, DROP COLUMN IF EXISTS software_version, DROP COLUMN IF EXISTS nvqf_level;
ALTER TABLE rooms DROP COLUMN IF EXISTS equipment_notes;
SQL);
    }
};
