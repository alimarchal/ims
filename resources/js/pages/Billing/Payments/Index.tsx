import { HandCoins } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { LinkButton, StatusPill } from '@/components/ui';
import { DateText, Money, StudentLink, type Option, type Paged, type StudentRef } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Row { id: string; number: string; student: StudentRef; received_on: string; method: string; amount: string; status: string; cashier: string | null; reference: string | null }
interface Props { payments: Paged<Row>; methods: Option[]; can: { collect: boolean } }

export default function PaymentsIndex({ payments, methods, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['payments'], defaults: { sort: '-received_on' } });
    const label = (m: string) => methods.find((x) => x.value === m)?.label ?? m;
    const filters: FilterDef[] = [
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'method', label: t('billing.method'), type: 'multiselect', options: methods },
        { key: 'status', label: t('billing.col.status'), type: 'multiselect', options: [{ value: 'posted', label: t('status.posted') }, { value: 'void', label: t('status.void') }] },
        { key: 'date', label: t('billing.col.date'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'number', header: t('billing.col.number'), sortKey: 'number', card: 'title', required: true, cell: (r) => <span className="ltr-iso font-medium">{r.number}</span>, value: (r) => r.number },
        { key: 'student', header: t('billing.student'), card: 'subtitle', cell: (r) => <StudentLink s={r.student} />, value: (r) => `${r.student.name} (${r.student.admission_no})` },
        { key: 'status', header: t('billing.col.status'), card: 'badge', cell: (r) => <StatusPill status={r.status} />, value: (r) => r.status },
        { key: 'received_on', header: t('billing.col.date'), sortKey: 'received_on', cell: (r) => <DateText value={r.received_on} />, value: (r) => r.received_on },
        { key: 'method', header: t('billing.method'), cell: (r) => <span>{label(r.method)}{r.reference ? <span className="ltr-iso block text-[12px] text-ink-3">{r.reference}</span> : null}</span>, value: (r) => label(r.method) },
        { key: 'cashier', header: t('billing.cashier'), show: 'lg', cell: (r) => r.cashier ?? '—', value: (r) => r.cashier },
        { key: 'amount', header: t('billing.col.amount'), sortKey: 'amount', align: 'end', cell: (r) => <Money value={r.amount} strong className={r.status === 'void' ? 'line-through opacity-60' : undefined} />, value: (r) => r.amount },
    ];
    const add = can.collect ? <LinkButton href="/payments/collect" variant="primary" icon={<HandCoins className="size-4" aria-hidden />}>{t('billing.collect')}</LinkButton> : null;
    return (
        <AppLayout title={t('billing.receipts')} subtitle={t('billing.receipts.subtitle', { n: payments.meta.total })} actions={add}>
            <DataList id="billing-payments" title={t('billing.receipts')} list={list} rows={payments.data} meta={payments.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/payments/${r.id}`} searchKey="q" searchPlaceholder={t('billing.searchReceipt')} filters={filters} columns={columns}
                emptyTitle={t('billing.receipts.empty')} emptyAction={add} />
        </AppLayout>
    );
}
