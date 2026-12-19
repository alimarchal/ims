import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { DateText, InvoiceStatus, Money, StudentLink, type Paged, type StudentRef } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row { id: string; number: string | null; status: string; student: StudentRef; issue_date: string; due_date: string; total: string; paid: string; balance: string; overdue: boolean }

export default function InvoicesIndex({ invoices }: { invoices: Paged<Row> }) {
    const { t } = useT();
    const list = useInertiaList({ only: ['invoices'], defaults: { sort: '-due_date' } });
    const filters: FilterDef[] = [
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'status', label: t('billing.col.status'), type: 'multiselect', options: ['scheduled', 'issued', 'partial', 'paid', 'void'].map((s) => ({ value: s, label: t(`status.${s}` as MessageKey) })) },
        { key: 'overdue', label: t('billing.overdue'), type: 'boolean', trueLabel: t('billing.overdueOnly') },
        { key: 'due', label: t('billing.col.due'), type: 'dateRange', fromKey: 'due_from', toKey: 'due_to' },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'number', header: t('billing.col.number'), sortKey: 'number', card: 'title', required: true, cell: (r) => <span className="ltr-iso font-medium">{r.number ?? t('billing.invoice.unissued')}</span>, value: (r) => r.number },
        { key: 'student', header: t('billing.student'), card: 'subtitle', cell: (r) => <StudentLink s={r.student} />, value: (r) => `${r.student.name} (${r.student.admission_no})` },
        { key: 'status', header: t('billing.col.status'), card: 'badge', cell: (r) => <InvoiceStatus status={r.status} overdue={r.overdue} />, value: (r) => (r.overdue ? 'overdue' : r.status) },
        { key: 'issue_date', header: t('billing.col.issued'), sortKey: 'issue_date', show: 'lg', cell: (r) => <DateText value={r.issue_date} />, value: (r) => r.issue_date },
        { key: 'due_date', header: t('billing.col.due'), sortKey: 'due_date', cell: (r) => <DateText value={r.due_date} />, value: (r) => r.due_date },
        { key: 'total', header: t('billing.total'), sortKey: 'total', align: 'end', cell: (r) => <Money value={r.total} />, value: (r) => r.total },
        { key: 'paid', header: t('billing.paid'), align: 'end', show: 'lg', cell: (r) => <Money value={r.paid} />, value: (r) => r.paid },
        { key: 'balance', header: t('billing.balance'), sortKey: 'balance', align: 'end', cell: (r) => <Money value={r.balance} strong danger={r.overdue} />, value: (r) => r.balance },
    ];
    return (
        <AppLayout title={t('billing.invoices')} subtitle={t('billing.invoices.subtitle', { n: invoices.meta.total })}>
            <DataList id="billing-invoices" title={t('billing.invoices')} list={list} rows={invoices.data} meta={invoices.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/invoices/${r.id}`} searchKey="q" searchPlaceholder={t('billing.searchInvoice')} filters={filters} columns={columns}
                emptyTitle={t('billing.invoices.empty')} />
        </AppLayout>
    );
}
