import { useMemo } from 'react';
import { Download, Printer } from 'lucide-react';
import { Card, buttonClass } from '@/components/ui';
import { DataList, serverViewStore, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { I18nLabel, PageMeta } from '@/types/core';

type Row = Record<string, string | number | null>;
interface Col { key: string; label: I18nLabel; type: 'text' | 'date' | 'number' | 'money' | 'percent'; align?: 'end'; total?: boolean }
interface Def { key: string; type: string; label: I18nLabel; options?: { value: string; label: string }[]; fromKey?: string; toKey?: string }
interface Report { key: string; title: I18nLabel; description: I18nLabel; columns: Col[]; filters: Def[]; period: [string, string] | null; default_sort: string; can_export: boolean }
interface Props { report: Report; rows: Row[]; meta: PageMeta; totals: Record<string, string | number>; applied: Record<string, string> }

function format(col: Col, v: string | number | null): string {
    if (v === null || v === '') return '';
    switch (col.type) {
        case 'money': return formatMoney(v, { decimals: 0 });
        case 'date': return formatDate(String(v));
        case 'number': return formatNumber(v);
        case 'percent': return `${formatNumber(v)}%`;
        default: return String(v);
    }
}

export default function ReportShow({ report, rows, meta, totals, applied }: Props) {
    const { t, pick } = useT();
    const list = useInertiaList({ only: ['rows', 'meta', 'totals', 'applied', 'report'], defaults: { sort: report.default_sort } });
    const store = useMemo(() => serverViewStore(report.key, '/reports/views'), [report.key]);
    const title = pick(report.title);

    const columns = useMemo<DataListColumn<Row>[]>(
        () =>
            report.columns.map((c, i) => ({
                key: c.key,
                header: pick(c.label),
                sortKey: c.key,
                align: c.align,
                cell: (r: Row) => format(c, r[c.key] ?? null),
                value: (r: Row) => (c.type === 'money' || c.type === 'number' || c.type === 'percent' ? (r[c.key] ?? '') : format(c, r[c.key] ?? null)),
                required: i === 0,
                card: i === 0 ? 'title' : i === 1 ? 'subtitle' : c.total && c.type === 'money' ? 'badge' : 'meta',
                show: i > 5 ? 'xl' : 'always',
            })),
        // eslint-disable-next-line react-hooks/exhaustive-deps
        [report.columns, pick],
    );

    const filters = useMemo<FilterDef[]>(
        () =>
            report.filters.map((f): FilterDef => {
                const label = pick(f.label);
                switch (f.type) {
                    case 'dateRange': return { key: f.key, label, type: 'dateRange', fromKey: f.fromKey ?? 'from', toKey: f.toKey ?? 'to' };
                    case 'select': return { key: f.key, label, type: 'select', options: f.options ?? [] };
                    case 'multiselect': return { key: f.key, label, type: 'multiselect', options: f.options ?? [] };
                    default: return { key: f.key, label, type: 'text', placeholder: f.key === 'as_of' ? 'YYYY-MM-DD' : undefined };
                }
            }),
        [report.filters, pick],
    );

    const hasSearch = report.filters.some((f) => f.key === 'q');
    const period = report.period ? `${formatDate(report.period[0])} – ${formatDate(report.period[1])}` : null;
    const totalCols = report.columns.filter((c) => c.total);

    return (
        <AppLayout
            title={title}
            subtitle={[pick(report.description), period].filter(Boolean).join(' · ')}
            backHref="/reports"
            actions={report.can_export ? (
                <div className="flex gap-2">
                    <a href={`/reports/${report.key}/export${list.queryString ? `?${list.queryString}` : ''}`} className={buttonClass('secondary')} data-testid="export-csv">
                        <Download className="size-4" aria-hidden />
                        {t('reports.exportCsv')}
                    </a>
                    {/* A4 PDF, portrait or landscape chosen from the column count (reporting module) */}
                    <a href={`/reporting/reports/${report.key}/pdf${list.queryString ? `?${list.queryString}` : ''}`} target="_blank" rel="noreferrer" className={buttonClass('secondary')} data-testid="export-pdf">
                        <Printer className="size-4" aria-hidden />
                        {t('reporting.print')}
                    </a>
                </div>
            ) : undefined}
        >
            <DataList<Row>
                id={report.key}
                title={title}
                list={list}
                rows={rows}
                meta={meta}
                rowKey={(r) => String(r.row_key)}
                columns={columns}
                filters={filters}
                searchKey={hasSearch ? 'q' : undefined}
                viewStore={store}
                simple={!report.can_export}
                emptyTitle={t('reports.empty')}
                exports={report.can_export ? [{ label: t('reports.exportCsvAll'), onClick: (qs) => { window.location.href = `/reports/${report.key}/export${qs ? `?${qs}` : ''}`; } }] : []}
            />
            {totalCols.length > 0 || meta.total > 0 ? (
                <Card className="print-scope mt-4" data-testid="report-totals">
                    <dl className="flex flex-wrap items-baseline gap-x-8 gap-y-3">
                        <div>
                            <dt className="text-[12px] font-medium text-ink-3">{t('reports.rows')}</dt>
                            <dd className="text-[18px] font-semibold text-ink tabular-nums">{formatNumber(meta.total)}</dd>
                        </div>
                        {totalCols.map((c) => (
                            <div key={c.key}>
                                <dt className="text-[12px] font-medium text-ink-3">{t('reports.total')}: {pick(c.label)}</dt>
                                <dd className="text-[18px] font-semibold text-ink tabular-nums">{format(c, totals[c.key] ?? 0)}</dd>
                            </div>
                        ))}
                    </dl>
                    <p className="mt-2 text-[12px] text-ink-3">{Object.keys(applied).length > 0 ? t('reports.filtered') : t('reports.defaultPeriod')}</p>
                </Card>
            ) : null}
        </AppLayout>
    );
}
