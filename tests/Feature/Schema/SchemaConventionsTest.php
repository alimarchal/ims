<?php

namespace Tests\Feature\Schema;

use App\Enums;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use App\Support\Database\MySqlSchema;
use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

uses(SchemaConventionsTestHelpers::class);

/** Structural rules of docs/database.md, checked against the live catalogue. */
test('every domain table has uuid pk and company id', function () {
    $columns = array_flip(SchemaColumns::read());
    foreach (self::DOMAIN_TABLES as $table) {
        $this->assertSame(['id'], collect(Schema::getIndexes($table))->firstWhere('primary', true)['columns'] ?? null, "{$table} primary key");
        $this->assertArrayHasKey("{$table}.id uuid", $columns);
        $this->assertArrayHasKey("{$table}.company_id uuid", $columns);
    }
});

test('postgresql and mysql have the same columns', function () {
    // both databases are compared with this one list; after a migration: UPDATE_SCHEMA_COLUMNS=1 vendor/bin/pest --filter="same columns"
    $file = __DIR__.'/schema-columns.txt';
    if (getenv('UPDATE_SCHEMA_COLUMNS')) {
        file_put_contents($file, implode("\n", SchemaColumns::read())."\n");
    }
    $want = file($file, FILE_IGNORE_NEW_LINES);
    $have = SchemaColumns::read();

    $this->assertSame([], array_values(array_diff($want, $have)), 'missing or different here');
    $this->assertSame([], array_values(array_diff($have, $want)), 'not in schema-columns.txt');
});

test('mysql has every trigger of the schema', function () {
    if (! Sql::isMySql()) {
        $this->markTestSkipped('PostgreSQL builds its triggers in the migrations');
    }
    $this->assertSame([], MySqlSchema::missingTriggers());
});

test('every foreign key is covered by an index', function () {
    $missing = [];
    foreach (self::DOMAIN_TABLES as $table) {
        $indexes = array_column(Schema::getIndexes($table), 'columns');
        foreach (Schema::getForeignKeys($table) as $fk) {
            $want = $fk['columns'];
            $withoutCompany = array_values(array_diff($want, ['company_id']));
            sort($want);
            // the full key, the key without company_id, or company_id + the first (selective) referencing column
            $covers = function (array $index) use ($want, $withoutCompany): bool {
                $lead = array_slice($index, 0, count($want));
                sort($lead);

                return $lead === $want || ($withoutCompany !== [] && (array_slice($index, 0, count($withoutCompany)) === $withoutCompany
                    || array_slice($index, 0, 2) === ['company_id', $withoutCompany[0]]));
            };
            if (! collect($indexes)->contains($covers)) {
                $missing[] = "{$table}.{$fk['name']} (".implode(',', $fk['columns']).')';
            }
        }
    }

    $this->assertSame([], $missing, 'foreign keys without a leading index');
});

test('money is numeric 14 2 and times are timestamptz', function () {
    if (! Sql::isMySql()) { // MariaDB/MySQL have no type with a time zone: the connection fixes the zone
        $naive = DB::table('information_schema.columns')->whereIn('table_name', self::DOMAIN_TABLES)->where('data_type', 'timestamp without time zone')->pluck('column_name', 'table_name');
        $this->assertSame([], $naive->all(), 'timestamp without time zone');
        $this->assertSame(2, DB::table('pg_extension')->whereIn('extname', ['btree_gist', 'pg_trgm'])->count());
    }

    $money = preg_grep('/^('.implode('|', self::DOMAIN_TABLES).')\.(amount|unit_amount|discount_amount|subtotal|discount_total|fine_total|total|paid_amount|balance|new_amount|old_unit_amount|new_unit_amount|cap) /', SchemaColumns::read());
    $this->assertNotEmpty($money);
    $this->assertSame([], array_values(preg_grep('/ decimal\(14,2\)( null)?$/', $money, PREG_GREP_INVERT)));
});

test('check lists match the php enums', function () {
    foreach (self::ENUM_CHECKS as $column => $enum) {
        [$table, $col] = explode('.', $column);
        // inline column CHECKs are named <table>_<column>_check by PostgreSQL; the MariaDB/MySQL schema keeps the names
        $def = Sql::isMySql()
            ? DB::table('information_schema.check_constraints')->whereRaw('constraint_schema = database()')->where('constraint_name', "{$table}_{$col}_check")->selectRaw('check_clause AS def')->value('def')
            : DB::table('pg_constraint')->where('contype', 'c')->whereRaw('conrelid = ?::regclass', [$table])
                ->where('conname', "{$table}_{$col}_check")->selectRaw('pg_get_constraintdef(oid) AS def')->value('def');
        $this->assertNotNull($def, "CHECK list for {$column}");
        // PostgreSQL: 'a'::text; MySQL: _utf8mb4\'a\'
        preg_match_all("/'([^'\\\\]+)\\\\?'/", $def, $m);
        $db = $m[1];
        $php = array_column($enum::cases(), 'value');
        sort($db);
        sort($php);
        $this->assertSame($php, $db, "{$column} vs ".class_basename($enum));
    }
});

test('every domain model is company scoped and never eager loads', function () {
    $files = glob(app_path('Models/{Student,Academic,Fee,Billing,Certificate,Messaging,Lookup,Calendar}/*.php'), GLOB_BRACE);
    $this->assertGreaterThanOrEqual(46, count($files));

    foreach ($files as $file) {
        $class = 'App\\Models\\'.Str::of($file)->after(app_path('Models').'/')->beforeLast('.php')->replace('/', '\\');
        $this->assertContains(BelongsToCompany::class, class_uses_recursive($class), $class);
        $model = new $class;
        $this->assertSame([], (fn () => $this->with)->call($model), "{$class} must not declare \$with");
        $this->assertNotContains('company_id', $model->getFillable(), "{$class} company_id is not mass assignable");
        if (in_array(BelongsToBranch::class, class_uses_recursive($class), true)) {
            $this->assertNotContains('branch_id', $model->getFillable(), "{$class}: branch_id comes from BelongsToBranch");
        }
        $this->assertContains($model->getTable(), self::DOMAIN_TABLES, $class);
    }
});

trait SchemaConventionsTestHelpers
{
    /** table.column => enum whose values must equal the CHECK list */
    private const ENUM_CHECKS = [
        'students.gender' => Enums\Gender::class,
        'student_guardians.relationship' => Enums\GuardianRelationship::class,
        'contact_points.kind' => Enums\ContactKind::class,
        'lookups.type' => Enums\LookupType::class,
        'districts.region' => Enums\DistrictRegion::class,
        'programs.kind' => Enums\ProgramKind::class,
        'courses.duration_unit' => Enums\DurationUnit::class,
        'program_courses.duration_unit' => Enums\DurationUnit::class,
        'programs.billing_mode' => Enums\BillingMode::class,
        'rooms.kind' => Enums\RoomKind::class,
        'holidays.kind' => Enums\HolidayKind::class,
        'enrollments.status' => Enums\EnrollmentStatus::class,
        'enrollment_items.status' => Enums\EnrollmentItemStatus::class,
        'attendance.status' => Enums\AttendanceStatus::class,
        'assessment_components.code' => Enums\AssessmentComponentCode::class,
        'fee_types.kind' => Enums\FeeKind::class,
        'discount_scheme_fee_kinds.fee_kind' => Enums\FeeKind::class,
        'discount_schemes.type' => Enums\DiscountType::class,
        'late_fee_rules.type' => Enums\DiscountType::class,
        'fee_revisions.apply_to' => Enums\FeeRevisionScope::class,
        'fee_revisions.status' => Enums\FeeRevisionStatus::class,
        'invoices.status' => Enums\InvoiceStatus::class,
        'payments.method' => Enums\PaymentMethod::class,
        'refunds.method' => Enums\PaymentMethod::class,
        'payments.status' => Enums\PaymentStatus::class,
        'certificate_templates.orientation' => Enums\CertificateOrientation::class,
        'message_outbox.channel' => Enums\MessageChannel::class,
        'message_outbox.status' => Enums\MessageStatus::class,
        'reminder_rules.event' => Enums\ReminderEvent::class,
    ];
}
