<?php

namespace App\Services\Catalog\Import;

use App\Models\Academic\Course;
use App\Models\Academic\PacePlan;
use App\Models\Academic\Program;
use App\Models\Branch;
use App\Models\Fee\FeeRate;
use App\Models\Fee\FeeType;
use App\Support\Tenancy\CurrentTenant;
use Illuminate\Support\Facades\DB;

/** Builds the template and the export of the catalogue as an .xlsx workbook (or one CSV sheet). Rows are company-scoped by the models. */
final class CatalogWorkbook
{
    /** @return array<string, array{headers: list<string>, rows: list<list<scalar|null>>, lists?: array<int,string>, widths?: list<int>}> */
    public function sheets(bool $withData, bool $withFees = true): array
    {
        $headers = CatalogSheets::headers();
        $out = [];
        foreach (CatalogSheets::ORDER as $key) {
            if ($key === CatalogSheets::FEE_RATES && ! $withFees) {
                continue;
            }
            $lists = [];
            foreach (CatalogSheets::lists($key) as $col => $values) {
                $lists[array_search($col, $headers[$key], true)] = implode(',', $values);
            }
            $out[CatalogSheets::TITLES[$key]] = [
                'key' => $key, 'headers' => $headers[$key], 'lists' => $lists,
                'rows' => $withData ? $this->rows($key) : CatalogSheets::examples($key),
            ];
        }

        return $out;
    }

    /** @return list<list<scalar|null>> */
    public function rows(string $key): array
    {
        return match ($key) {
            CatalogSheets::COURSES => Course::query()->orderBy('code')->get()->map(fn (Course $c) => [
                $c->code, $c->name, $c->name_ur, $c->credit_hours, $c->category?->value, $c->duration_value, $c->duration_unit?->value,
                $c->hours_per_day !== null ? (float) $c->hours_per_day : null, $c->room_kind?->value, $c->nvqf_level, $c->software_version, $c->is_active ? 'yes' : 'no',
            ])->all(),
            CatalogSheets::PROGRAMS => Program::query()->orderBy('code')->get()->map(fn (Program $p) => [
                $p->code, $p->name, $p->name_ur, $p->kind?->value, $p->duration_months, $p->category?->value, $p->billing_mode?->value ?? $p->getRawOriginal('billing_mode'),
                $p->nvqf_level, $p->note, $p->is_active ? 'yes' : 'no',
            ])->all(),
            CatalogSheets::PROGRAM_COURSES => DB::table('program_courses as pc')
                ->join('programs as p', fn ($j) => $j->on('p.id', '=', 'pc.program_id')->on('p.company_id', '=', 'pc.company_id'))
                ->join('courses as c', fn ($j) => $j->on('c.id', '=', 'pc.course_id')->on('c.company_id', '=', 'pc.company_id'))
                ->where('pc.company_id', $this->company())->orderBy('p.code')->orderBy('pc.sequence')
                ->get(['p.code as pcode', 'c.code as ccode', 'pc.sequence'])->map(fn ($r) => [$r->pcode, $r->ccode, $r->sequence])->all(),
            CatalogSheets::FEE_RATES => $this->feeRows(),
        };
    }

    /** @return list<list<scalar|null>> */
    private function feeRows(): array
    {
        $types = FeeType::query()->pluck('code', 'id');
        $courses = Course::query()->pluck('code', 'id');
        $programs = Program::query()->pluck('code', 'id');
        $paces = PacePlan::query()->pluck('code', 'id');
        $branches = Branch::query()->pluck('code', 'id');

        return FeeRate::query()->orderBy('fee_type_id')->orderBy('effective_from')->get()->map(fn (FeeRate $r) => [
            $types[$r->fee_type_id] ?? null, $courses[$r->course_id] ?? null, $programs[$r->program_id] ?? null, $paces[$r->pace_plan_id] ?? null,
            $branches[$r->branch_id] ?? null, (float) $r->amount, $r->effective_from->toDateString(), $r->effective_to?->toDateString(), $r->reason,
        ])->sortBy(fn ($r) => [$r[0], $r[1] ?? $r[2] ?? '', $r[6]])->values()->all();
    }

    private function company(): string
    {
        return app(CurrentTenant::class)->companyId() ?? abort(403);
    }
}
