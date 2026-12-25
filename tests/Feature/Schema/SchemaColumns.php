<?php

namespace Tests\Feature\Schema;

use App\Support\Database\Sql;
use Illuminate\Support\Facades\DB;

/** The columns of the connected database in words that are the same for PostgreSQL, MariaDB and MySQL, e.g. "uuid", "decimal(14,2) null". */
final class SchemaColumns
{
    /** PostgreSQL has exclusion constraints and advisory locks for what these do. */
    private const MYSQL_ONLY_TABLES = ['app_locks'];

    /** @return list<string> "table.column kind", sorted */
    public static function read(): array
    {
        // MariaDB keeps json as longtext with a json_valid() check
        $json = DB::connection()->getDriverName() === 'mariadb'
            ? DB::table('information_schema.check_constraints')->whereRaw("constraint_schema = database() AND check_clause LIKE '%json_valid(%'")
                ->selectRaw('concat(table_name, \'.\', constraint_name) AS c')->pluck('c')->flip()->all()
            : [];
        $extra = Sql::pick("''", 'extra');
        $rows = DB::select("SELECT c.table_name AS t, c.column_name AS c, lower(c.data_type) AS type, c.numeric_precision AS p, c.numeric_scale AS s, c.is_nullable AS n,
                c.character_maximum_length AS len, {$extra} AS extra, ".Sql::pick("''", 'c.column_type').' AS full_type
            FROM information_schema.columns c JOIN information_schema.tables t ON t.table_schema = c.table_schema AND t.table_name = c.table_name
            WHERE c.table_schema = '.Sql::pick('current_schema()', 'database()')." AND t.table_type = 'BASE TABLE'");
        $out = [];
        foreach ($rows as $r) {
            // invisible columns only carry a unique key that PostgreSQL writes as a partial index
            if (in_array($r->t, self::MYSQL_ONLY_TABLES, true) || str_contains(strtoupper($r->extra), 'INVISIBLE')) {
                continue;
            }
            $out[] = "{$r->t}.{$r->c} ".(isset($json["{$r->t}.{$r->c}"]) ? 'json' : self::kind($r)).($r->n === 'YES' ? ' null' : '');
        }
        sort($out);

        return $out;
    }

    private static function kind(object $r): string
    {
        return match (true) {
            $r->type === 'uuid', in_array($r->type, ['char', 'varchar'], true) && (int) $r->len === 36 => 'uuid',
            $r->type === 'boolean', $r->full_type === 'tinyint(1)' => 'bool',
            in_array($r->type, ['numeric', 'decimal'], true) => "decimal({$r->p},{$r->s})",
            str_ends_with($r->type, 'int'), $r->type === 'integer' => 'int',
            str_starts_with($r->type, 'timestamp'), $r->type === 'datetime' => 'timestamp',
            str_starts_with($r->type, 'time') => 'time',
            in_array($r->type, ['json', 'jsonb', 'array'], true) => 'json',
            in_array($r->type, ['date', 'bytea'], true) => $r->type,
            default => 'text',
        };
    }
}
