import { HandCoins, Paperclip } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { LinkButton, StatusPill } from '@/components/ui';
import { DateText, Money, StudentLink, type Option, type Paged, type StudentRef } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Row { id: string; number: string; student: StudentRef; received_on: string; method: string; amount: string; status: string; cashier: string | null; reference: string | null; branch: string | null; attachments: number }
interface Props { payments: Paged<Row>; methods: Option[]; cashiers: Option[]; branches: Option[]; can: { collect: boolean } }

export default function PaymentsIndex({ payments, methods, cashiers, branches, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['payments'], defaults: { sort: '-received_on' } });
    const label = (m: string) => methods.find((x) => x.value === m)?.label ?? m;
    const filters: FilterDef[] = [
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'method', label: t('billing.method'), type: 'multiselect', options: methods },
        { key: 'status', label: t('billing.col.status'), type: 'multiselect', options: [{ value: 'posted', label: t('status.posted') }, { value: 'void', label: t('status.void') }] },
        ...(branches.length > 1 ? [{ key: 'branch', label: t('billing.col.branch'), type: 'multiselect' as const, options: branches }] : []),
        ...(cashiers.length > 1 ? [{ key: 'cashier', label: t('billing.cashier'), type: 'multiselect' as const, options: cashiers }] : []),
        { key: 'date', label: t('billing.col.date'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
        { key: 'amount', label: t('billing.col.amount'), type: 'numberRange', minKey: 'amount_min', maxKey: 'amount_max' },
        { key: 'attachment', label: t('billing.attachments'), type: 'select', options: [{ value: 'yes', label: t('billing.attach.with') }, { value: 'no', label: t('billing.attach.without') }] },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'number', header: t('billing.col.number'), sortKey: 'number', card: 'title', required: true, cell: (r) => <span className="inline-flex items-center gap-1.5"><span className="ltr-iso font-medium">{r.number}</span>{r.attachments > 0 ? <Paperclip className="size-3.5 text-ink-3" aria-label={t('billing.attach.with')} /> : null}</span>, value: (r) => r.number },
        { key: 'student', header: t('billing.student'), card: 'subtitle', cell: (r) => <StudentLink s={r.student} />, value: (r) => `${r.student.name} (${r.student.admission_no})` },
        { key: 'status', header: t('billing.col.status'), card: 'badge', cell: (r) => <StatusPill status={r.status} />, value: (r) => r.status },
        { key: 'received_on', header: t('billing.col.date'), sortKey: 'received_on', cell: (r) => <DateText value={r.received_on} />, value: (r) => r.received_on },
        { key: 'method', header: t('billing.method'), cell: (r) => <span>{label(r.method)}{r.reference ? <span className="ltr-iso block text-[12px] text-ink-3">{r.reference}</span> : null}</span>, value: (r) => label(r.method) },
        ...(branches.length > 1 ? [{ key: 'branch', header: t('billing.col.branch'), show: 'lg' as const, cell: (r: Row) => r.branch ?? '—', value: (r: Row) => r.branch }] : []),
        { key: 'cashier', header: t('billing.cashier'), show: 'lg', cell: (r) => r.cashier ?? '—', value: (r) => r.cashier },
        { key: 'amount', header: t('billing.col.amount'), sortKey: 'amount', align: 'end', cell: (r) => <Money value={r.amount} strong className={r.status === 'void' ? 'line-through opacity-60' : undefined} />, value: (r) => r.amount, total: (r) => (r.status === 'void' ? 0 : r.amount) },
    ];
    const add = can.collect ? <LinkButton href="/payments/collect" variant="primary" icon={<HandCoins className="size-4" aria-hidden />}>{t('billing.collect')}</LinkButton> : null;
    return (
        <AppLayout title={t('billing.receipts')} subtitle={t('billing.receipts.subtitle', { n: payments.meta.total })} actions={add}>
            <DataList id="billing-payments" title={t('billing.receipts')} list={list} rows={payments.data} meta={payments.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/payments/${r.id}`} searchKey="q" quickKey="status" searchPlaceholder={t('billing.searchReceipt')} filters={filters} columns={columns}
                emptyTitle={t('billing.receipts.empty')} emptyAction={add} />
        </AppLayout>
    );
}
