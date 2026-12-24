import { router } from '@inertiajs/react';
import { Download } from 'lucide-react';
import { Money, PayrollNav, SimpleTable, monthName } from '@/components/payroll/parts';
import { PrintButton, PrintHeader, PrintSignatures } from '@/components/print';
import { Card, EmptyState, Input, SegmentedControl } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

type Report = 'teachers' | 'months' | 'share' | 'deductions' | 'balances';
interface Column { key: string; label: string; money?: boolean }
interface Props {
    filters: { report: Report; from: string; to: string };
    table: { columns: Column[]; rows: Record<string, string | number | null>[]; totals: Record<string, string> };
}

export default function PayrollReports({ filters, table }: Props) {
    const { t, locale } = useT();
    const go = (patch: Partial<Props['filters']>) => router.get('/payroll/reports', { ...filters, ...patch }, { preserveState: true, preserveScroll: true });
    const qs = new URLSearchParams(filters).toString();
    const reports: Report[] = ['teachers', 'months', 'share', 'deductions', 'balances'];
    return (
        <AppLayout title={t('payroll.reports.title')} subtitle={t('payroll.reports.subtitle')}
            actions={<div className="flex gap-2"><a href={`/payroll/reports/export.csv?${qs}`} className="inline-flex h-11 items-center gap-2 rounded-[11px] px-3 text-[15px] font-medium text-ink-2 hover:bg-hover lg:h-9 lg:text-sm"><Download className="size-4" aria-hidden />CSV</a><PrintButton scoped title={t(`payroll.report.${filters.report}` as MessageKey)} /></div>}>
            <PayrollNav active="reports" />
            <Card flush className="mb-5 flex flex-wrap items-end gap-3 px-4 py-4 sm:px-6 print:hidden">
                <div className="-mx-1 max-w-full overflow-x-auto px-1">
                    <SegmentedControl label={t('payroll.reports.title')} value={filters.report} onChange={(r) => go({ report: r })} options={reports.map((r) => ({ value: r, label: t(`payroll.report.${r}` as MessageKey) }))} />
                </div>
                {filters.report !== 'balances' ? (
                    <div className="flex gap-2">
                        <Input type="month" dir="ltr" label={t('payroll.reports.from')} value={filters.from} onChange={(e) => e.target.value && go({ from: e.target.value })} fieldClassName="w-40" />
                        <Input type="month" dir="ltr" label={t('payroll.reports.to')} value={filters.to} onChange={(e) => e.target.value && go({ to: e.target.value })} fieldClassName="w-40" />
                    </div>
                ) : null}
            </Card>
            <Card className="print-scope print:p-0">
                <div className="print-only"><PrintHeader currency title={t(`payroll.report.${filters.report}` as MessageKey)} subtitle={filters.report === 'balances' ? undefined : `${monthName(filters.from, locale)} – ${monthName(filters.to, locale)}`} /></div>
                {table.rows.length === 0 ? <EmptyState compact title={t('payroll.reports.none')} /> : (
                    <SimpleTable head={<tr>{table.columns.map((c) => <th key={c.key} className={c.money || c.key === 'rate' ? '!text-end' : undefined}>{c.label}</th>)}</tr>}
                        foot={<tr>{table.columns.map((c, i) => <td key={c.key} className={c.money ? 'text-end' : undefined}>{i === 0 ? t('payroll.reports.total') : c.money ? <Money value={table.totals[c.key]} /> : ''}</td>)}</tr>}>
                        {table.rows.map((r, k) => (
                            <tr key={k}>{table.columns.map((c) => <td key={c.key} className={c.money || c.key === 'rate' ? 'text-end tabular-nums' : undefined}>{c.money ? <Money value={r[c.key]} danger={Number(r[c.key]) < 0} /> : c.key === 'rate' ? `${Number(r[c.key])}%` : String(r[c.key] ?? '—')}</td>)}</tr>
                        ))}
                    </SimpleTable>
                )}
                <div className="print-only"><PrintSignatures /></div>
            </Card>
        </AppLayout>
    );
}
