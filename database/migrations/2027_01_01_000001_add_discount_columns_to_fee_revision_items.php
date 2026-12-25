<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// A re-priced line may carry a percent discount that scales with the unit amount. To restore a line EXACTLY on "undo" the
// revision item remembers the discount before and after, next to the old/new unit amount (catalog module owns fee revisions).
return new class extends Migration
{
    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::unprepared(<<<'SQL'
ALTER TABLE fee_revision_items
    ADD COLUMN old_discount_amount numeric(14,2) NOT NULL DEFAULT 0 CHECK (old_discount_amount >= 0),
    ADD COLUMN new_discount_amount numeric(14,2) NOT NULL DEFAULT 0 CHECK (new_discount_amount >= 0);
SQL);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        DB::unprepared('ALTER TABLE fee_revision_items DROP COLUMN IF EXISTS old_discount_amount, DROP COLUMN IF EXISTS new_discount_amount;');
    }
};
