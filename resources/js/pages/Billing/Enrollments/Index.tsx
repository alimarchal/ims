import { useState } from 'react';
import { BadgeCheck, Plus } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Badge, LinkButton, StatusPill } from '@/components/ui';
import { DateText, StudentLink, type Option, type Paged, type StudentRef } from '@/components/billing/parts';
import { StatusDialog, type StatusTarget } from '@/components/lifecycle/StatusDialog';
import { usePermission } from '@/lib/permissions';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Row { id: string; student: StudentRef; program: string; program_code: string; pace: string; enrolled_on: string; joining_date: string; status: string; price_locked: boolean; teacher: string | null; branch: string | null; discounted: boolean }
interface Props { enrollments: Paged<Row>; programs: Option[]; paces: Option[]; teachers: Option[]; branches: Option[]; can: { create: boolean; money: boolean } }

export default function EnrollmentsIndex({ enrollments, programs, paces, teachers, branches, can }: Props) {
    const { t } = useT();
    const perm = usePermission();
    const [target, setTarget] = useState<StatusTarget | null>(null);
    const list = useInertiaList({ only: ['enrollments'], defaults: { sort: '-enrolled_on' } });
    const statuses = ['active', 'completed', 'frozen', 'inactive', 'dropped', 'transferred'];

    const filters: FilterDef[] = [
        { key: 'q', label: t('billing.search'), type: 'text' },
        { key: 'status', label: t('billing.col.status'), type: 'multiselect', options: statuses.map((s) => ({ value: s, label: t(`status.${s}` as MessageKey) })) },
        { key: 'program', label: t('billing.col.program'), type: 'multiselect', options: programs },
        { key: 'pace', label: t('billing.pace'), type: 'multiselect', options: paces },
        ...(teachers.length > 0 ? [{ key: 'teacher', label: t('billing.teacher'), type: 'select' as const, options: teachers }] : []),
        ...(branches.length > 1 ? [{ key: 'branch', label: t('billing.col.branch'), type: 'multiselect' as const, options: branches }] : []),
        { key: 'discount', label: t('billing.discounts'), type: 'select', options: [
            { value: 'any', label: t('billing.filter.discountAny') }, { value: 'manual', label: t('billing.manual') }, { value: 'none', label: t('billing.filter.discountNone') },
        ] },
        { key: 'enrolled', label: t('billing.col.enrolledOn'), type: 'dateRange', fromKey: 'enrolled_from', toKey: 'enrolled_to' },
        { key: 'joining', label: t('billing.col.starts'), type: 'dateRange', fromKey: 'joining_from', toKey: 'joining_to' },
        ...(can.money ? [{ key: 'dues', label: t('billing.dues'), type: 'boolean' as const, trueLabel: t('billing.filter.withDues') }] : []),
    ];
    const columns: DataListColumn<Row>[] = [
        { key: 'student', header: t('billing.student'), card: 'title', required: true, cell: (r) => <StudentLink s={r.student} />, value: (r) => `${r.student.name} (${r.student.admission_no})` },
        { key: 'program', header: t('billing.col.program'), card: 'subtitle', cell: (r) => <span>{r.program} <span className="text-ink-3">· {r.pace}</span></span>, value: (r) => `${r.program} · ${r.pace}` },
        { key: 'status', header: t('billing.col.status'), card: 'badge', cell: (r) => <StatusPill status={r.status} />, value: (r) => r.status },
        { key: 'enrolled_on', header: t('billing.col.enrolledOn'), sortKey: 'enrolled_on', cell: (r) => <DateText value={r.enrolled_on} />, value: (r) => r.enrolled_on },
        { key: 'joining_date', header: t('billing.col.starts'), sortKey: 'joining_date', cell: (r) => <DateText value={r.joining_date} />, value: (r) => r.joining_date },
        { key: 'teacher', header: t('billing.teacher'), show: 'lg', cell: (r) => r.teacher ?? <span className="text-ink-3">—</span>, value: (r) => r.teacher },
        ...(branches.length > 1 ? [{ key: 'branch', header: t('billing.col.branch'), show: 'lg' as const, cell: (r: Row) => r.branch ?? '—', value: (r: Row) => r.branch }] : []),
        { key: 'discount', header: t('billing.col.discount'), show: 'xl', cell: (r) => (r.discounted ? <Badge tone="success">{t('common.yes')}</Badge> : <span className="text-ink-3">—</span>), value: (r) => (r.discounted ? 'yes' : '') },
        { key: 'lock', header: t('billing.priceLock'), show: 'lg', cell: (r) => (r.price_locked ? <Badge tone="info">{t('billing.locked')}</Badge> : <span className="text-ink-3">—</span>), value: (r) => (r.price_locked ? 'yes' : '') },
    ];
    const add = can.create ? <LinkButton href="/enrollments/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('billing.enrol.new')}</LinkButton> : null;

    return (
        <AppLayout title={t('billing.enrollments')} subtitle={t('billing.enrollments.subtitle', { n: enrollments.meta.total })} actions={add}>
            <DataList id="billing-enrollments" title={t('billing.enrollments')} list={list} rows={enrollments.data} meta={enrollments.meta} rowKey={(r) => r.id}
                rowHref={(r) => `/enrollments/${r.id}`} searchKey="q" quickKey="status" searchPlaceholder={t('billing.searchHint')} filters={filters} columns={columns}
                rowActions={perm.can('lifecycle.manage') ? (r) => [
                    { key: 'open', label: t('common.view'), href: `/enrollments/${r.id}` },
                    { key: 'status', label: t('students.status.change'), icon: <BadgeCheck className="size-4" aria-hidden />, onClick: () => setTarget({ ids: [r.student.id], enrollmentId: r.id }), hidden: !['active', 'frozen', 'inactive'].includes(r.status) },
                ] : undefined}
                emptyTitle={t('billing.enrollments.empty')} emptyAction={add} />
            <StatusDialog target={target} onClose={() => setTarget(null)} onDone={() => { setTarget(null); list.reload(); }} />
        </AppLayout>
    );
}
