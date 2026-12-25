import { router } from '@inertiajs/react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Badge, useToast } from '@/components/ui';
import { DateText, Money, StudentLink, Totals, type Paged, type StudentRef } from '@/components/billing/parts';
import AppLayout from '@/layouts/AppLayout';
import { useT } from '@/lib/i18n';

interface Row { student: StudentRef; phone: string | null; invoices: number; overdue: string; oldest_due: string; days: number }
interface Props { rows: Paged<Row>; totals: { students: number; amount: string }; branches: { value: string; label: string }[]; can: { remind: boolean; collect: boolean } }

export default function Defaulters({ rows, totals, branches, can }: Props) {
    const { t } = useT();
    const toast = useToast();
    const list = useInertiaList({ only: ['rows', 'totals'] });
    const filters: FilterDef[] = [
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'min_days', label: t('billing.defaulters.minDays'), type: 'select', options: [7, 15, 30, 60, 90].map((d) => ({ value: String(d), label: t('billing.defaulters.days', { n: d }) })) },
        ...(branches.length > 1 ? [{ key: 'branch', label: t('reporting.branch'), type: 'multiselect' as const, options: branches }] : []),
    ];
    const remind = (r: Row) => router.post(`/billing/defaulters/${r.student.id}/remind`, {}, { preserveScroll: true, preserveState: true, onSuccess: () => toast.success(t('billing.defaulters.reminded', { name: r.student.name })) });
    const columns: DataListColumn<Row>[] = [
        { key: 'student', header: t('billing.student'), card: 'title', required: true, cell: (r) => <StudentLink s={{ ...r.student, phone: r.phone }} />, value: (r) => `${r.student.name} (${r.student.admission_no})` },
        { key: 'days', header: t('billing.defaulters.late'), card: 'badge', cell: (r) => <Badge tone={r.days > 30 ? 'danger' : 'warning'}>{t('billing.defaulters.days', { n: r.days })}</Badge>, value: (r) => r.days },
        { key: 'oldest', header: t('billing.defaulters.oldest'), cell: (r) => <DateText value={r.oldest_due} />, value: (r) => r.oldest_due },
        { key: 'invoices', header: t('billing.invoices'), align: 'end', cell: (r) => <span className="tabular-nums">{r.invoices}</span>, value: (r) => r.invoices },
        { key: 'overdue', header: t('billing.overdue'), align: 'end', cell: (r) => <Money value={r.overdue} strong danger />, value: (r) => r.overdue, total: (r) => r.overdue },
    ];
    return (
        <AppLayout title={t('billing.defaulters')} subtitle={t('billing.defaulters.subtitle')}>
            <div className="mb-4 max-w-xl">
                <Totals items={[{ label: t('billing.defaulters.students'), value: totals.students }, { label: t('billing.overdue'), value: <Money value={totals.amount} />, tone: 'danger' }]} />
            </div>
            <DataList id="billing-defaulters" title={t('billing.defaulters')} list={list} rows={rows.data} meta={rows.meta} rowKey={(r) => r.student.id}
                rowHref={(r) => `/billing/students/${r.student.id}/statement`} searchKey="q" searchPlaceholder={t('billing.searchHint')} filters={filters} columns={columns}
                rowActions={(r) => [
                    { key: 'collect', label: t('billing.collect'), href: `/payments/collect?student=${r.student.id}`, hidden: !can.collect },
                    { key: 'remind', label: t('billing.defaulters.remind'), onClick: () => remind(r), hidden: !can.remind },
                    { key: 'statement', label: t('billing.statement'), href: `/billing/students/${r.student.id}/statement` },
                ]}
                emptyTitle={t('billing.defaulters.empty')} />
        </AppLayout>
    );
}
