<?php

namespace App\Support\Database;

use Illuminate\Support\Facades\DB;

/*
 | Raw SQL pieces that PostgreSQL and MariaDB/MySQL write differently. Everything else in a raw query should be SQL that both
 | understand: CAST(x AS date), CASE instead of FILTER, "x IS NULL, x" instead of NULLS LAST, row_number() instead of DISTINCT ON.
 | The MariaDB/MySQL connections run with ANSI_QUOTES and PIPES_AS_CONCAT, so "name" is an identifier and || joins text on all of them.
 */
final class Sql
{
    public static function isMySql(): bool
    {
        return in_array(DB::connection()->getDriverName(), ['mysql', 'mariadb'], true);
    }

    /** Pick the SQL for the current database. */
    public static function pick(string $pgsql, string $mysql): string
    {
        return self::isMySql() ? $mysql : $pgsql;
    }

    public static function text(string $x): string
    {
        return self::pick("({$x})::text", "CAST({$x} AS char)");
    }

    public static function int(string $x): string
    {
        return self::pick("({$x})::int", "CAST({$x} AS signed)");
    }

    /** Whole days from $from to $to (both dates). */
    public static function daysBetween(string $from, string $to): string
    {
        return self::pick("(CAST({$to} AS date) - CAST({$from} AS date))", "DATEDIFF({$to}, {$from})");
    }

    /** A date moved by a number of days (an SQL expression, may be negative). */
    public static function addDays(string $date, string $days): string
    {
        return self::pick("(CAST({$date} AS date) + ({$days})::int)", "DATE_ADD(CAST({$date} AS date), INTERVAL ({$days}) DAY)");
    }

    public static function addMonths(string $date, string $months): string
    {
        return self::pick("CAST(CAST({$date} AS date) + ({$months})::int * interval '1 month' AS date)", "DATE_ADD(CAST({$date} AS date), INTERVAL ({$months}) MONTH)");
    }

    public static function addMinutes(string $time, string $minutes): string
    {
        return self::pick("({$time} + ({$minutes}) * interval '1 minute')", "DATE_ADD({$time}, INTERVAL ({$minutes}) MINUTE)");
    }

    public static function monthStart(string $date): string
    {
        return self::pick("CAST(date_trunc('month', {$date}) AS date)", "CAST(DATE_FORMAT({$date}, '%Y-%m-01') AS date)");
    }

    /** 2026-12 */
    public static function yearMonth(string $date): string
    {
        return self::pick("to_char({$date}, 'YYYY-MM')", "DATE_FORMAT({$date}, '%Y-%m')");
    }

    public static function year(string $date): string
    {
        return self::pick("to_char({$date}, 'YYYY')", "DATE_FORMAT({$date}, '%Y')");
    }

    /** 09:30 */
    public static function hourMinute(string $time): string
    {
        return self::pick("to_char({$time}, 'HH24:MI')", "TIME_FORMAT({$time}, '%H:%i')");
    }

    /** Full years between a birth date and a day. */
    public static function age(string $day, string $birth): string
    {
        return self::pick("extract(year from age(CAST({$day} AS date), {$birth}))", "TIMESTAMPDIFF(YEAR, {$birth}, {$day})");
    }

    /** Values of a group joined into one text; $order is an ORDER BY list. With $distinct, order by the value itself or leave it out. */
    public static function join(string $x, string $separator = ', ', ?string $order = null, bool $distinct = false): string
    {
        $d = $distinct ? 'DISTINCT ' : '';
        $by = $order === null ? '' : " ORDER BY {$order}";
        $myBy = $distinct && $order === null ? " ORDER BY {$x}" : $by; // PostgreSQL sorts distinct values by itself
        $sep = str_replace("'", "''", $separator);

        return self::pick("string_agg({$d}({$x})::text, '{$sep}'{$by})", "GROUP_CONCAT({$d}{$x}{$myBy} SEPARATOR '{$sep}')");
    }

    /** Equal, where NULL equals NULL. */
    public static function same(string $a, string $b): string
    {
        return self::pick("({$a} IS NOT DISTINCT FROM {$b})", "({$a} <=> {$b})");
    }

    /** A json column's key as text (NULL when missing or json null). */
    public static function json(string $column, string $key): string
    {
        return self::pick("({$column} ->> '{$key}')", "NULLIF(JSON_UNQUOTE(JSON_EXTRACT({$column}, '$.\"{$key}\"')), 'null')");
    }

    /** Case-insensitive LIKE. MariaDB/MySQL compare text columns without case already. */
    public static function ilike(): string
    {
        return self::pick('ilike', 'like');
    }

    /** One caller at a time for $key until the surrounding transaction ends. */
    public static function lock(string $key): void
    {
        if (DB::transactionLevel() === 0) {
            throw new \LogicException('Sql::lock() needs an open transaction.');
        }
        if (self::isMySql()) {
            // the row stays locked until commit or rollback
            DB::statement('INSERT INTO app_locks (name) VALUES (?) ON DUPLICATE KEY UPDATE name = VALUES(name)', [hash('sha256', $key)]);

            return;
        }
        DB::select('SELECT pg_advisory_xact_lock(hashtextextended(?, 0))', [$key]);
    }

    /** ORDER BY of a column that may be NULL, with PostgreSQL's order everywhere: NULLs last going up, first going down. */
    public static function order(string $x, bool $descending = false): string
    {
        return $descending ? self::pick("{$x} DESC", "{$x} IS NULL DESC, {$x} DESC") : self::pick($x, "{$x} IS NULL, {$x}");
    }

    /**
     * Give many rows their own values with few statements.
     *
     * @param  array<string, string>  $columns  name => PostgreSQL type
     * @param  list<array<string, mixed>>  $rows  each with id and every column
     */
    public static function updateRows(string $table, array $columns, array $rows): void
    {
        $names = ['id', ...array_keys($columns)];
        $set = implode(', ', array_map(fn ($c) => self::pick($c, "t.{$c}")." = v.{$c}", array_keys($columns)));
        foreach (array_chunk($rows, 500) as $chunk) {
            if (self::isMySql()) {
                $first = 'SELECT '.implode(', ', array_map(fn ($c) => "? AS {$c}", $names));
                $next = ' UNION ALL SELECT '.implode(', ', array_fill(0, count($names), '?'));
                $sql = "UPDATE {$table} t JOIN ({$first}".str_repeat($next, count($chunk) - 1).") v ON v.id = t.id SET {$set}";
            } else {
                $row = '(?::uuid, '.implode(', ', array_map(fn ($type) => "?::{$type}", $columns)).')';
                $sql = "UPDATE {$table} t SET {$set} FROM (VALUES ".implode(', ', array_fill(0, count($chunk), $row)).') v ('.implode(', ', $names).') WHERE t.id = v.id';
            }
            DB::update($sql, array_merge(...array_map(fn ($r) => array_map(fn ($c) => $r[$c], $names), $chunk)));
        }
    }
}
