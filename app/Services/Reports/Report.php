<?php

namespace App\Services\Reports;

use App\Enums\PaymentMethod;
use Illuminate\Database\Query\Builder;

/**
 * One report: columns, hidden filters and ONE tenant-scoped query. The engine (ReportRunner) wraps the query to sort, paginate,
 * total and stream it, so definitions only describe rows. Every query must select a unique text `row_key`.
 *
 * Column: key, label [en, ur], type text|date|number|money|percent, align, total (sum in the totals row), sortable (default true).
 * Filter: key, type text|select|multiselect|dateRange|number|boolean, label [en, ur] (+ options, fromKey/toKey).
 */
abstract class Report
{
    abstract public function key(): string;

    /** @return array{en: string, ur: string} */
    abstract public function title(): array;

    /** @return array{en: string, ur: string} */
    abstract public function description(): array;

    /** @return list<array<string, mixed>> */
    abstract public function columns(ReportContext $c): array;

    /** @return list<array<string, mixed>> */
    abstract public function filters(ReportContext $c): array;

    abstract public function query(ReportContext $c): Builder;

    public function permission(): string
    {
        return 'reports.view';
    }

    public function icon(): string
    {
        return 'reports';
    }

    /** Default sort (`-key` = descending). */
    public function defaultSort(): string
    {
        return $this->columnsKeys()[0] ?? 'row_key';
    }

    /** Human readable period line, shown under the title ("01-Dec-2026 to 19-Dec-2026"). */
    public function period(ReportContext $c): ?array
    {
        return null;
    }

    /**
     * Totals that are not the sum of the rows, e.g. students who appear in several rows count once. Replaces the sums by key.
     *
     * @return array<string, int|string>
     */
    public function ownTotals(ReportContext $c): array
    {
        return [];
    }

    /** @return list<string> */
    protected function columnsKeys(): array
    {
        return [];
    }

    /** Branch select, only meaningful (and only offered) when the viewer can see more than one branch. */
    protected function branchFilter(ReportContext $c): array
    {
        $scope = $c->scope();
        $opts = $scope->branchId === null && count($scope->branchIds) > 1
            ? $c->c('branches as b')->whereIn('b.id', $scope->branchIds)->orderBy('b.code')->get(['b.id', 'b.name'])->map(fn ($b) => ['value' => $b->id, 'label' => $b->name])->all()
            : [];

        return $opts === [] ? [] : [['key' => 'branch', 'type' => 'select', 'label' => ['en' => 'Branch', 'ur' => 'برانچ'], 'options' => $opts]];
    }

    /** @return list<array{value: string, label: string}> */
    protected function methodOptions(): array
    {
        return array_map(fn (PaymentMethod $m) => ['value' => $m->value, 'label' => $m->label()], PaymentMethod::real());
    }
}
