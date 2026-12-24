import { useState } from 'react';
import { Download, Printer } from 'lucide-react';
import { PdfPreview } from '@/components/print';
import { Button, Card, buttonClass } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Amount, scopeName, scopeOptions, type ScopeProps } from '@/components/accounting/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

type Row = Record<string, string>;
interface Result { columns: string[]; rows: Row[]; totals: Record<string, string>; from: string; to: string; as_of?: boolean; needs_account?: boolean; account?: { code: string; name: string } }
interface Props extends ScopeProps { report: string; result: Result; filters: Record<string, string>; accounts: { code: string; name: string }[] }

const TEXT = new Set(['code', 'account', 'student', 'section', 'date', 'voucher', 'description']);

export default function ReportShow({ report, result, accounts, ...scope }: Props) {
    const { t } = useT();
    const [pdf, setPdf] = useState(false);
    const list = useInertiaList({ only: ['result', 'filters', 'selection'] });
    const title = t(`accounting.report.${report}` as MessageKey);
    const branchOptions = scopeOptions(t, scope);
    const qs = list.queryString;
    const filters: FilterDef[] = [
        ...(branchOptions.length > 1 ? [{ key: 'branch', label: t('accounting.scope'), type: 'select' as const, options: branchOptions }] : []),
        { key: 'period', label: t('accounting.filter.period'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
        ...(report === 'general-ledger' ? [{ key: 'account', label: t('accounting.col.account'), type: 'select' as const, options: accounts.map((a) => ({ value: a.code, label: `${a.code} · ${a.name}` })) }] : []),
    ];
    const columns: DataListColumn<Row>[] = result.columns.map((c, i) => ({
        key: c,
        header: t(`accounting.col.${c}` as MessageKey),
        align: TEXT.has(c) ? undefined : 'end',
        wrap: c === 'description',
        required: i === 0,
        card: i === 0 ? 'title' : i === 1 ? 'subtitle' : c === 'total' || c === 'amount' || c === 'balance' ? 'badge' : 'meta',
        show: i > 5 ? 'xl' : 'always',
        cell: (r: Row) => {
            const v = r[c] ?? '';
            if (c === 'date') return formatDate(v);
            if (c === 'section') return t(`accounting.section.${v}` as MessageKey);
            if (c === 'voucher') return <a className="ltr-iso text-accent" dir="ltr" href={`/accounting/vouchers/${v}${scope.selection ? `?branch=${scope.selection}` : ''}`} onClick={(e) => e.stopPropagation()}>{v}</a>;
            return TEXT.has(c) ? v : Number(v) === 0 && c !== 'balance' ? '' : <Amount value={v} />;
        },
        value: (r: Row) => r[c] ?? '',
    }));
    const period = result.as_of ? t('accounting.asOf', { d: formatDate(result.to) }) : t('accounting.period', { from: formatDate(result.from), to: formatDate(result.to) });
    const subtitle = [scopeName(t, scope), period, result.account ? `${result.account.code} ${result.account.name}` : null].filter(Boolean).join(' · ');

    return (
        <AppLayout title={title} subtitle={subtitle} backHref="/accounting/reports"
            actions={
                <div className="flex gap-2">
                    <a href={`/accounting/reports/${report}/export.csv${qs ? `?${qs}` : ''}`} className={buttonClass('secondary')} data-testid="export-csv"><Download className="size-4" aria-hidden />{t('accounting.exportCsv')}</a>
                    <Button variant="primary" icon={<Printer className="size-4" aria-hidden />} onClick={() => setPdf(true)} disabled={result.needs_account} data-testid="export-pdf">{t('accounting.reports.print')}</Button>
                </div>
            }>
            <DataList<Row>
                id={`accounting-${report}`} title={title} list={list} rows={result.rows.map((r, i) => ({ ...r, _k: String(i) }))} meta={null} rowKey={(r) => r._k ?? ''}
                columns={columns} filters={filters}
                emptyTitle={result.needs_account ? t('accounting.chooseAccount') : t('accounting.noRows')}
            />
            {Object.keys(result.totals).length > 0 ? (
                <Card className="print-scope mt-4" data-testid="report-totals">
                    <dl className="flex flex-wrap items-baseline gap-x-8 gap-y-3">
                        {Object.entries(result.totals).map(([k, v]) => (
                            <div key={k}>
                                <dt className="text-[12px] font-medium text-ink-3">{t(`accounting.totals.${k}` as MessageKey)}</dt>
                                <dd className="text-[18px] font-semibold"><Amount value={v} strong /></dd>
                            </div>
                        ))}
                    </dl>
                </Card>
            ) : null}
            <PdfPreview open={pdf} onClose={() => setPdf(false)} title={title} src={pdf ? `/accounting/reports/${report}/export.pdf${qs ? `?${qs}` : ''}` : null} />
        </AppLayout>
    );
}
