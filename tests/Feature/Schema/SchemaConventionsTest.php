<?php

namespace Tests\Feature\Schema;

use App\Enums;
use App\Models\Concerns\BelongsToBranch;
use App\Models\Concerns\BelongsToCompany;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/** Structural rules of docs/database.md, checked against the live catalogue. */
class SchemaConventionsTest extends SchemaTestCase
{
    /** table.column => enum whose values must equal the CHECK list */
    private const ENUM_CHECKS = [
        'students.gender' => Enums\Gender::class,
        'student_guardians.relationship' => Enums\GuardianRelationship::class,
        'contact_points.kind' => Enums\ContactKind::class,
        'student_documents.kind' => Enums\StudentDocumentKind::class,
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

    public function test_every_domain_table_has_uuid_pk_and_company_id(): void
    {
        foreach (self::DOMAIN_TABLES as $table) {
            $pk = DB::selectOne('SELECT a.attname, format_type(a.atttypid, a.atttypmod) AS type FROM pg_index i
                JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = ANY (i.indkey) WHERE i.indrelid = ?::regclass AND i.indisprimary', [$table]);
            $this->assertSame(['id', 'uuid'], [$pk?->attname, $pk?->type], "{$table} primary key");

            $company = DB::selectOne("SELECT is_nullable, data_type FROM information_schema.columns WHERE table_name = ? AND column_name = 'company_id'", [$table]);
            $this->assertSame(['NO', 'uuid'], [$company?->is_nullable, $company?->data_type], "{$table}.company_id");
        }
    }

    public function test_every_foreign_key_is_covered_by_an_index(): void
    {
        $missing = [];
        $fks = DB::select("SELECT c.conname, c.conrelid::regclass::text AS tbl, c.conrelid,
                (SELECT array_agg(a.attname ORDER BY k.ord) FROM unnest(c.conkey) WITH ORDINALITY k(attnum, ord)
                  JOIN pg_attribute a ON a.attrelid = c.conrelid AND a.attnum = k.attnum) AS cols
            FROM pg_constraint c WHERE c.contype = 'f' AND c.conrelid::regclass::text = ANY (?)", ['{'.implode(',', self::DOMAIN_TABLES).'}']);

        foreach ($fks as $fk) {
            $cols = self::pgArray($fk->cols);
            $withoutCompany = array_values(array_diff($cols, ['company_id']));
            $indexes = DB::select('SELECT (SELECT array_agg(a.attname ORDER BY k.ord) FROM unnest(i.indkey::int2[]) WITH ORDINALITY k(attnum, ord)
                    JOIN pg_attribute a ON a.attrelid = i.indrelid AND a.attnum = k.attnum) AS cols
                FROM pg_index i WHERE i.indrelid = ?', [$fk->conrelid]);

            $covered = false;
            foreach ($indexes as $ix) {
                $ixCols = self::pgArray($ix->cols ?? '{}');
                $lead = array_slice($ixCols, 0, count($cols));
                sort($lead);
                $want = $cols;
                sort($want);
                // the full key, the key without company_id, or company_id + the first (selective) referencing column
                if ($lead === $want || ($withoutCompany !== [] && (array_slice($ixCols, 0, count($withoutCompany)) === $withoutCompany
                    || array_slice($ixCols, 0, 2) === ['company_id', $withoutCompany[0]]))) {
                    $covered = true;
                    break;
                }
            }
            if (! $covered) {
                $missing[] = "{$fk->tbl}.{$fk->conname} (".implode(',', $cols).')';
            }
        }

        $this->assertSame([], $missing, 'foreign keys without a leading index');
    }

    public function test_money_is_numeric_14_2_and_times_are_timestamptz(): void
    {
        $list = '{'.implode(',', self::DOMAIN_TABLES).'}';
        $naive = DB::select("SELECT table_name, column_name FROM information_schema.columns
            WHERE table_name = ANY (?) AND data_type = 'timestamp without time zone'", [$list]);
        $this->assertSame([], $naive, 'timestamp without time zone');

        $money = DB::select("SELECT table_name, column_name, numeric_precision, numeric_scale FROM information_schema.columns
            WHERE table_name = ANY (?) AND column_name IN ('amount', 'unit_amount', 'discount_amount', 'subtotal', 'discount_total', 'fine_total',
                'total', 'paid_amount', 'balance', 'new_amount', 'old_unit_amount', 'new_unit_amount', 'cap')", [$list]);
        $this->assertNotEmpty($money);
        foreach ($money as $col) {
            $this->assertSame([14, 2], [(int) $col->numeric_precision, (int) $col->numeric_scale], "{$col->table_name}.{$col->column_name}");
        }

        $this->assertSame(2, DB::table('pg_extension')->whereIn('extname', ['btree_gist', 'pg_trgm'])->count());
    }

    public function test_check_lists_match_the_php_enums(): void
    {
        foreach (self::ENUM_CHECKS as $column => $enum) {
            [$table, $col] = explode('.', $column);
            // inline column CHECKs are named <table>_<column>_check by PostgreSQL
            $def = DB::table('pg_constraint')->where('contype', 'c')->whereRaw('conrelid = ?::regclass', [$table])
                ->where('conname', "{$table}_{$col}_check")->selectRaw('pg_get_constraintdef(oid) AS def')->value('def');
            $this->assertNotNull($def, "CHECK list for {$column}");
            preg_match_all("/'([^']+)'::/", $def, $m);
            $db = $m[1];
            $php = $enum::values();
            sort($db);
            sort($php);
            $this->assertSame($php, $db, "{$column} vs ".class_basename($enum));
        }
    }

    public function test_every_domain_model_is_company_scoped_and_never_eager_loads(): void
    {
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
    }

    private static function pgArray(string $value): array
    {
        $inner = trim($value, '{}');

        return $inner === '' ? [] : explode(',', $inner);
    }
}
