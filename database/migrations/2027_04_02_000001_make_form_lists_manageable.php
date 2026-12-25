<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Settings > Form lists: a blood group can be switched off (codes stay fixed by the CHECK) and a phone network gets an Urdu name.
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE blood_groups ADD COLUMN IF NOT EXISTS is_active boolean NOT NULL DEFAULT true;
ALTER TABLE phone_networks ADD COLUMN IF NOT EXISTS name_ur varchar(40);

UPDATE phone_networks n SET name_ur = v.ur
  FROM (VALUES ('jazz', 'جاز'), ('zong', 'زونگ'), ('telenor', 'ٹیلی نار'), ('ufone', 'یوفون'), ('scom', 'ایس کام'), ('other', 'دیگر')) AS v (code, ur)
 WHERE n.code = v.code AND n.name_ur IS NULL;
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE phone_networks DROP COLUMN IF EXISTS name_ur;
ALTER TABLE blood_groups DROP COLUMN IF EXISTS is_active;
SQL);
    }
};
