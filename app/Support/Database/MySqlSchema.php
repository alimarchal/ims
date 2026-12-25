<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 | The IMS tables on MariaDB and MySQL.
 |
 | The migrations up to LAST are written for PostgreSQL (partial indexes, exclusion constraints, plpgsql). On MariaDB/MySQL the
 | first of them (FIRST) builds the same finished tables from database/schema/ims-mysql*.sql and the others have nothing to do.
 | Migrations after LAST must run on every supported database: use the schema builder and App\Support\Database\Sql.
 */
final class MySqlSchema
{
    public const FIRST = '2026_12_20_000001_create_companies_and_branches_tables';

    public const LAST = '2027_04_09_000001_allow_billing_corrections';

    /** True when this migration is covered by the ready-made MariaDB/MySQL schema (called first in up() and down()). */
    public static function covers(string $file, bool $down = false): bool
    {
        if (! Sql::isMySql()) {
            return false;
        }
        if (basename($file, '.php') === self::FIRST) {
            $down ? self::drop() : self::create();
        }

        return true;
    }

    public static function create(): void
    {
        self::run(self::statements('ims-mysql.sql', '/;\s*$/m'));
        self::run(self::statements('ims-mysql-triggers.sql', '/^\$\$\s*$/m'));
    }

    /** @return list<string> triggers of the ready-made schema that this database lacks */
    public static function missingTriggers(): array
    {
        preg_match_all('/^CREATE TRIGGER `(\w+)`/m', (string) file_get_contents(database_path('schema/ims-mysql-triggers.sql')), $m);
        $have = DB::table('information_schema.triggers')->whereRaw('trigger_schema = database()')->selectRaw('trigger_name AS name')->pluck('name')->all();

        return array_values(array_diff($m[1], $have));
    }

    private static function drop(): void
    {
        preg_match_all('/^CREATE TABLE `(\w+)`/m', (string) file_get_contents(database_path('schema/ims-mysql.sql')), $m);
        DB::unprepared('DROP VIEW IF EXISTS `enrollment_item_teacher_links`');
        Schema::withoutForeignKeyConstraints(function () use ($m) {
            foreach (array_reverse($m[1]) as $table) {
                Schema::dropIfExists($table);
            }
        });
    }

    /** @return list<string> */
    private static function statements(string $file, string $separator): array
    {
        $sql = preg_replace('/^--.*$/m', '', (string) file_get_contents(database_path('schema/'.$file)));

        return array_values(array_filter(array_map('trim', preg_split($separator, $sql))));
    }

    /** @param list<string> $statements */
    private static function run(array $statements): void
    {
        foreach ($statements as $statement) {
            DB::unprepared($statement);
        }
    }
}
