import { useState } from 'react';
import { router } from '@inertiajs/react';
import { CalendarX, Trash2 } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { DateText, Money, PayrollNav, type Option, type Paged } from '@/components/payroll/parts';
import { AbsenceModal, LeaveList, type Leave } from '@/components/payroll/staff';
import { Badge, Button, IconButton, Input, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row { id: string; date: string; kind: string; is_paid: boolean; classes: number; amount: string | null; reason: string | null; person: string | null; profile_id: string }
interface Props { month: string; absences: Paged<Row>; leaves: Leave[]; people: Option[]; can: { manage: boolean } }

export default function Absences({ month, absences, leaves, people, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const list = useInertiaList({ only: ['absences', 'leaves', 'month'], defaults: { sort: '-absent_on' } });
    const [add, setAdd] = useState(false);
    const del = async (r: Row) => {
        const res = await dialog.confirm({ title: `${t('common.delete')}: ${r.person} · ${r.date}`, danger: true, confirmLabel: t('common.delete') });
        if (res.confirmed) router.delete(`/payroll/absences/${r.id}`, { preserveScroll: true });
    };
    const filters: FilterDef[] = [
        { key: 'person', label: t('payroll.absence.person'), type: 'multiselect', options: people },
        { key: 'kind', label: t('payroll.rule.kind'), type: 'multiselect', options: ['leave', 'absent', 'missed_class'].map((k) => ({ value: k, label: t(`payroll.absence.${k}` as MessageKey) })) },
        { key: 'paid', label: t('payroll.absence.kind'), type: 'select', options: [{ value: 'no', label: t('payroll.absence.unpaidOnly') }, { value: 'yes', label: t('payroll.absence.paidOnly') }] },
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'date', header: t('payroll.date'), sortKey: 'absent_on', card: 'subtitle', cell: (r) => <DateText value={r.date} />, value: (r) => r.date },
        { key: 'person', header: t('payroll.absence.person'), card: 'title', required: true, cell: (r) => <a href={`/payroll/staff/${r.profile_id}`} className="font-medium hover:underline">{r.person}</a>, value: (r) => r.person },
        { key: 'kind', header: t('payroll.absence.kind'), card: 'badge', cell: (r) => <span>{t(`payroll.absence.${r.kind}` as MessageKey)}{r.classes ? ` · ${r.classes}` : ''}{r.is_paid ? <Badge tone="success" className="ms-2">{t('payroll.absence.paidOnly')}</Badge> : null}</span>, value: (r) => r.kind },
        { key: 'reason', header: t('payroll.absence.reason'), show: 'lg', cell: (r) => r.reason ?? '', value: (r) => r.reason },
        { key: 'amount', header: t('payroll.absence.cut'), align: 'end', cell: (r) => (r.is_paid ? '—' : r.amount !== null ? <Money value={r.amount} /> : <span className="text-ink-3">{t('payroll.absence.byRule')}</span>), value: (r) => r.amount, total: (r) => (r.is_paid ? 0 : r.amount) },
        { key: 'x', header: '', cell: (r) => (can.manage ? <IconButton size="sm" label={t('common.delete')} icon={<Trash2 className="size-4" aria-hidden />} onClick={(e) => { e.preventDefault(); e.stopPropagation(); void del(r); }} /> : null), value: () => '' },
    ];
    const goMonth = (m: string) => list.setFilters({ ...list.query.filters, month: m });
    return (
        <AppLayout title={t('payroll.tab.absences')} subtitle={t('payroll.absence.subtitle')}
            actions={can.manage && people.length ? <Button variant="primary" icon={<CalendarX className="size-4" aria-hidden />} onClick={() => setAdd(true)}>{t('payroll.absence.add')}</Button> : undefined}>
            <PayrollNav active="absences" />
            <LeaveList leaves={leaves} canManage={can.manage} />
            <DataList id="payroll-absences" title={t('payroll.tab.absences')} list={list} rows={absences.data} meta={absences.meta} rowKey={(r) => r.id}
                searchKey="q" searchPlaceholder={t('payroll.staff.search')} filters={filters} columns={columns}
                toolbar={<Input type="month" dir="ltr" label={t('payroll.month')} hideLabel value={month} onChange={(e) => e.target.value && goMonth(e.target.value)} fieldClassName="w-44" />} emptyTitle={t('payroll.absence.none')} />
            {add ? <AbsenceModal url="/payroll/absences" people={people} onClose={() => setAdd(false)} /> : null}
        </AppLayout>
    );
}
