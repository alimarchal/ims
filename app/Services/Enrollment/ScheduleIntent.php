<?php

namespace App\Services\Enrollment;

use Illuminate\Support\Facades\DB;

/**
 * Works out the intended dates (enrollment_items.planned_from + length, invoices.due_anchor / due_offset) of schedules that were stored
 * without them: rows from before the columns existed, and the demo data. Reads the stored dates with today's calendar.
 */
final class ScheduleIntent
{
    public static function fill(?string $companyId = null): void
    {
        DB::unprepared(<<<'SQL'
CREATE OR REPLACE FUNCTION pg_temp.ims_open_day(d date, c uuid, b uuid) RETURNS boolean LANGUAGE sql STABLE AS $f$
    SELECT NOT EXISTS (SELECT 1 FROM holidays h WHERE h.company_id = c AND h.date = d AND h.is_closed AND (h.branch_id IS NULL OR h.branch_id = b))
       AND NOT (SELECT o.v @> to_jsonb(extract(dow FROM d)::int) OR o.v @> to_jsonb(extract(dow FROM d)::int::text) FROM (SELECT coalesce(
            (SELECT s.value FROM settings s WHERE s.company_id = c AND s.key = 'calendar.weekly_off_days' AND (s.branch_id IS NULL OR s.branch_id = b)
             ORDER BY s.branch_id IS NULL LIMIT 1), '[0]'::jsonb) AS v) o)
$f$;
CREATE OR REPLACE FUNCTION pg_temp.ims_open_days(a date, z date, c uuid, b uuid) RETURNS int LANGUAGE sql STABLE AS $f$
    SELECT count(*)::int FROM generate_series(a, z, interval '1 day') g WHERE pg_temp.ims_open_day(g::date, c, b)
$f$;
SQL);
        $only = $companyId === null ? '' : 'AND e.company_id = '.DB::getPdo()->quote($companyId);

        // a run in weeks / months keeps that length when its end agrees with it; every other run has its number of working days
        DB::unprepared(<<<SQL
WITH runs AS (
    SELECT i.id, i.starts_on, i.ends_on, i.status, e.company_id AS c, e.branch_id AS b, e.joining_date, p.course_mode = 'parallel' AS parallel,
        max(i.ends_on) OVER (PARTITION BY i.enrollment_id ORDER BY i.sequence ROWS BETWEEN UNBOUNDED PRECEDING AND 1 PRECEDING) AS prev,
        coalesce(pc.duration_value, k.duration_value) AS v, CASE WHEN pc.duration_value IS NULL THEN k.duration_unit ELSE pc.duration_unit END AS u
    FROM enrollment_items i
    JOIN enrollments e ON e.id = i.enrollment_id
    JOIN programs p ON p.id = e.program_id
    JOIN courses k ON k.id = i.course_id
    LEFT JOIN program_courses pc ON pc.program_id = e.program_id AND pc.course_id = i.course_id
    WHERE e.status IN ('active', 'frozen', 'inactive') {$only}
), spans AS (
    SELECT r.*, CASE WHEN r.u IN ('weeks', 'months') AND r.v > 0 THEN (r.starts_on + (r.v || ' ' || r.u)::interval)::date - 1 END AS span_end FROM runs r
    WHERE r.status IN ('planned', 'running', 'paused')
), lengths AS (
    SELECT s.*, s.span_end IS NOT NULL AND s.ends_on <= s.span_end AND pg_temp.ims_open_days(s.ends_on + 1, s.span_end, s.c, s.b) = 0 AS by_span FROM spans s
)
UPDATE enrollment_items t SET
    length_value = CASE WHEN l.by_span THEN l.v ELSE greatest(1, pg_temp.ims_open_days(l.starts_on, l.ends_on, l.c, l.b)) END,
    length_unit = CASE WHEN l.by_span THEN l.u ELSE 'days' END,
    planned_from = CASE
        WHEN l.prev < l.starts_on AND NOT l.parallel AND pg_temp.ims_open_days(l.prev + 1, l.starts_on - 1, l.c, l.b) = 0 THEN NULL
        WHEN (l.prev IS NULL OR l.parallel) AND l.joining_date < l.starts_on AND pg_temp.ims_open_days(l.joining_date, l.starts_on - 1, l.c, l.b) = 0 THEN l.joining_date
        ELSE l.starts_on END
FROM lengths l WHERE t.id = l.id AND t.length_value IS NULL;

WITH bills AS (
    SELECT v.id, v.due_date, e.company_id AS c, e.branch_id AS b, coalesce(
        (SELECT i.starts_on FROM invoice_lines l JOIN enrollment_items i ON i.id = l.enrollment_item_id WHERE l.invoice_id = v.id ORDER BY i.sequence LIMIT 1),
        (SELECT i.ends_on FROM enrollment_items i WHERE i.enrollment_id = e.id AND EXISTS (SELECT 1 FROM invoice_lines l JOIN fee_types f ON f.id = l.fee_type_id
            WHERE l.invoice_id = v.id AND f.kind IN ('diploma', 'exam', 'other')) ORDER BY i.sequence DESC LIMIT 1)) AS ref
    FROM invoices v JOIN enrollments e ON e.id = v.enrollment_id
    WHERE v.status IN ('scheduled', 'issued', 'partial') AND e.status IN ('active', 'frozen', 'inactive') AND v.due_anchor IS NULL {$only}
)
UPDATE invoices t SET
    due_anchor = CASE WHEN b.due_date - b.ref BETWEEN 0 AND 31 THEN NULL ELSE b.due_date END,
    due_offset = CASE WHEN EXISTS (SELECT 1 FROM holidays h WHERE h.company_id = b.c AND h.date = b.due_date AND h.is_closed AND (h.branch_id IS NULL OR h.branch_id = b.b)) THEN NULL
        WHEN b.due_date - b.ref BETWEEN 0 AND 31 THEN b.due_date - b.ref ELSE 0 END
FROM bills b WHERE t.id = b.id;
SQL);
    }
}
