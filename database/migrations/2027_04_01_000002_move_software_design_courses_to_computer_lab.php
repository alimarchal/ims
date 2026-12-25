<?php

use App\Support\Database\MySqlSchema;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

// Software design courses (Photoshop, Illustrator, video editing, AutoCAD ...) are taught in the computer lab; the design lab is for
// fine arts only. They were seeded with room kind design_lab, so no single room suited a diploma that mixes them with office courses.
// Only the seeded codes that still say design_lab change: a room kind the institute chose itself is left alone.
return new class extends Migration
{
    private const CODES = ['PS', 'AI', 'INDESIGN', 'PREMIERE', 'AFTEREFX', 'VIDEDIT', 'CDR', 'UIUX', 'ACAD', 'SKETCHUP'];

    public function up(): void
    {
        if (MySqlSchema::covers(__FILE__)) {
            return;
        }
        DB::table('courses')->whereIn('code', self::CODES)->where('room_kind', 'design_lab')
            ->update(['room_kind' => 'computer_lab', 'updated_at' => now()]);
    }

    public function down(): void
    {
        if (MySqlSchema::covers(__FILE__, true)) {
            return;
        }
        // Not reversed: afterwards a moved course cannot be told apart from one that was set to computer_lab by hand.
    }
};
