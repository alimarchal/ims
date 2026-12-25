<?php

namespace App\Services\Reports\Definitions;

use App\Services\Reports\Report;
use App\Services\Reports\ReportContext;
use App\Support\Database\Sql;
use Illuminate\Database\Query\Builder;

/** What an applied fee revision changed on invoice lines (old vs new price), so management can see the effect. */
class FeeRevisionImpactReport extends Report
{
    public function key(): string
    {
        return 'fee-revision-impact';
    }

    public function title(): array
    {
        return ['en' => 'Fee revision impact', 'ur' => 'فیس تبدیلی کا اثر'];
    }

    public function description(): array
    {
        return ['en' => 'Old and new price of every invoice line touched by a fee revision.', 'ur' => 'فیس میں تبدیلی سے متاثر ہر لائن کی پرانی اور نئی قیمت۔'];
    }

    public function icon(): string
    {
        return 'fee_rates';
    }

    public function defaultSort(): string
    {
        return '-effective_from';
    }

    public function columns(ReportContext $c): array
    {
        return [
            ['key' => 'revision', 'label' => ['en' => 'Revision', 'ur' => 'ترمیم'], 'type' => 'text'],
            ['key' => 'effective_from', 'label' => ['en' => 'Effective', 'ur' => 'نفاذ'], 'type' => 'date'],
            ['key' => 'student', 'label' => ['en' => 'Student', 'ur' => 'طالب علم'], 'type' => 'text'],
            ['key' => 'number', 'label' => ['en' => 'Invoice', 'ur' => 'انوائس'], 'type' => 'text'],
            ['key' => 'old_total', 'label' => ['en' => 'Old', 'ur' => 'پرانی'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'new_total', 'label' => ['en' => 'New', 'ur' => 'نئی'], 'type' => 'money', 'align' => 'end', 'total' => true],
            ['key' => 'delta', 'label' => ['en' => 'Change', 'ur' => 'فرق'], 'type' => 'money', 'align' => 'end', 'total' => true],
        ];
    }

    public function filters(ReportContext $c): array
    {
        $revs = $c->c('fee_revisions as fr')->where('fr.status', 'applied')->orderByDesc('fr.effective_from')->limit(60)->get(['fr.id', 'fr.title', 'fr.effective_from'])
            ->map(fn ($r) => ['value' => $r->id, 'label' => $r->title.' ('.$r->effective_from.')'])->all();

        return [
            ['key' => 'revision', 'type' => 'select', 'label' => ['en' => 'Revision', 'ur' => 'ترمیم'], 'options' => $revs],
            ...$this->branchFilter($c),
            ['key' => 'q', 'type' => 'text', 'label' => ['en' => 'Search', 'ur' => 'تلاش']],
        ];
    }

    public function query(ReportContext $c): Builder
    {
        $q = $c->q('invoices as i')->join('invoice_lines as il', 'il.invoice_id', '=', 'i.id')->join('fee_revision_items as fri', 'fri.invoice_line_id', '=', 'il.id')
            ->join('fee_revisions as fr', 'fr.id', '=', 'fri.fee_revision_id')->join('students as st', 'st.id', '=', 'i.student_id')
            ->where('il.company_id', $c->scope()->companyId)->where('fri.company_id', $c->scope()->companyId)->where('fr.company_id', $c->scope()->companyId)
            ->where('fr.status', 'applied')->where('fri.is_selected', true);

        if ($r = $c->filter('revision')) {
            $q->where('fr.id', $r);
        }
        if ($term = $c->filter('q')) {
            $q->where(fn ($w) => $w->whereRaw("lower(st.first_name || ' ' || coalesce(st.last_name, '')) like ?", [ReportContext::like($term)])
                ->orWhereRaw('lower(i.number) like ?', [ReportContext::like($term, true)]));
        }

        return $q->selectRaw(Sql::text('fri.id')." as row_key, fr.title as revision, fr.effective_from, st.first_name || ' ' || coalesce(st.last_name, '') as student, i.number,
            il.qty * fri.old_unit_amount as old_total, il.qty * fri.new_unit_amount as new_total, il.qty * (fri.new_unit_amount - fri.old_unit_amount) as delta");
    }
}
