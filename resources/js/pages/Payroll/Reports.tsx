import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Money, PayrollNav, SimpleTable, monthName } from '@/components/payroll/parts';
import { PrintMenu, prepareList, section } from '@/components/print';
import { Card, EmptyState, Input, SegmentedControl } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Report = 'teachers' | 'months' | 'share' | 'deductions' | 'balances';
interface Column { key: string; money?: boolean }
interface Props {
    filters: { report: Report; from: string; to: string };
    table: { columns: Column[]; rows: Record<string, string | number | null>[]; totals: Record<string, string> };
}

export default function PayrollReports({ filters, table }: Props) {
    const { t, locale } = useT();
    const go = (patch: Partial<Props['filters']>) => router.get('/payroll/reports', { ...filters, ...patch }, { preserveState: true, preserveScroll: true });
    const qs = new URLSearchParams(filters).toString();
    const reports: Report[] = ['teachers', 'months', 'share', 'deductions', 'balances'];
    const title = t(`payroll.report.${filters.report}` as MessageKey);
    const label = (c: Column) => t(`payroll.col.${c.key}` as MessageKey);
    const prepare = () => prepareList({
        title, signs: true,
        period: filters.report === 'balances' ? undefined : `${monthName(filters.from, locale)} – ${monthName(filters.to, locale)}`,
        sections: [{
            ...section(table.rows, table.columns.map((c) => ({ header: label(c), end: c.key === 'rate', total: c.money ? () => 0 : undefined, text: (r) => (c.money ? formatMoney(r[c.key]) : c.key === 'rate' ? `${Number(r[c.key])}%` : r[c.key]) }))),
            totals: table.columns.map((c, i) => (i === 0 ? t('payroll.reports.total') : c.money ? formatMoney(table.totals[c.key]) : '')),
        }],
    });
    return (
        <AppLayout title={t('payroll.reports.title')} subtitle={t('payroll.reports.subtitle')}
            actions={<div className="flex gap-2"><a href={`/payroll/reports/export.csv?${qs}`} className="inline-flex h-11 items-center gap-2 rounded-[11px] px-3 text-[15px] font-medium text-ink-2 hover:bg-hover lg:h-9 lg:text-sm"><Download className="size-4" aria-hidden />CSV</a><PrintMenu title={title} url={prepare} orient disabled={table.rows.length === 0} /></div>}>
            <PayrollNav active="reports" />
            <Card flush className="mb-5 flex flex-wrap items-end gap-3 px-4 py-4 sm:px-6">
                <div className="-mx-1 max-w-full overflow-x-auto px-1">
                    <SegmentedControl label={t('payroll.reports.title')} value={filters.report} onChange={(r) => go({ report: r })} options={reports.map((r) => ({ value: r, label: t(`payroll.report.${r}` as MessageKey) }))} />
                </div>
                {filters.report !== 'balances' ? (
                    <div className="flex max-w-full gap-2">
                        <Input type="month" dir="ltr" label={t('payroll.reports.from')} value={filters.from} onChange={(e) => e.target.value && go({ from: e.target.value })} fieldClassName="w-40 min-w-0" />
                        <Input type="month" dir="ltr" label={t('payroll.reports.to')} value={filters.to} onChange={(e) => e.target.value && go({ to: e.target.value })} fieldClassName="w-40 min-w-0" />
                    </div>
                ) : null}
            </Card>
            <Card>
                {table.rows.length === 0 ? <EmptyState compact title={t('payroll.reports.none')} /> : (
                    <SimpleTable className="[&_td]:!px-1.5 [&_th]:!px-1.5" head={<tr>{table.columns.map((c) => <th key={c.key} className={c.money || c.key === 'rate' ? '!text-end' : undefined}>{label(c)}</th>)}</tr>}
                        foot={<tr>{table.columns.map((c, i) => <td key={c.key} className={c.money ? 'text-end' : undefined}>{i === 0 ? t('payroll.reports.total') : c.money ? <Money value={table.totals[c.key]} /> : ''}</td>)}</tr>}>
                        {table.rows.map((r, k) => (
                            <tr key={k}>{table.columns.map((c) => <td key={c.key} className={c.money || c.key === 'rate' ? 'text-end tabular-nums' : undefined}>{c.money ? <Money value={r[c.key]} danger={Number(r[c.key]) < 0} /> : c.key === 'rate' ? `${Number(r[c.key])}%` : String(r[c.key] ?? '—')}</td>)}</tr>
                        ))}
                    </SimpleTable>
                )}
            </Card>
        </AppLayout>
    );
}
