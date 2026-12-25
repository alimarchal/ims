import { useState } from 'react';
import { BadgeCheck, Download, IdCard, UserPlus } from 'lucide-react';
import { Avatar, Badge, Button, buttonClass, LinkButton, StatusPill } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { StatusDialog, type StatusTarget } from '@/components/lifecycle/StatusDialog';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';
import type { StudentListRow, StudentOptions } from '@/components/students/types';

interface Props {
    students: { data: StudentListRow[]; meta: PageMeta };
    options: StudentOptions;
    teacher_only: boolean;
    can: { create: boolean; update: boolean; export: boolean; archive: boolean; all_branches: boolean; lifecycle: boolean };
}

export default function StudentsIndex({ students, options, teacher_only, can }: Props) {
    const { t, pick } = useT();
    const list = useInertiaList({ only: ['students'], defaults: { sort: '-admitted_on' } });
    const [target, setTarget] = useState<StatusTarget | null>(null);
    const [listKey, setListKey] = useState(0);
    const opts = (l: StudentOptions['statuses']) => l.map((o) => ({ value: o.value, label: pick(o) }));

    const filters: FilterDef[] = [
        { key: 'q', label: t('students.search'), type: 'text' },
        { key: 'status', label: t('students.col.status'), type: 'multiselect', options: opts(options.statuses) },
        ...(can.all_branches && options.branches.length > 1 ? [{ key: 'branch', label: t('students.col.branch'), type: 'multiselect' as const, options: opts(options.branches) }] : []),
        { key: 'program', label: t('students.filter.program'), type: 'multiselect', options: opts(options.programs) },
        { key: 'district', label: t('students.col.district'), type: 'multiselect', options: opts(options.districts) },
        { key: 'gender', label: t('students.person.gender'), type: 'multiselect', options: [
            { value: 'male', label: t('students.gender.male') }, { value: 'female', label: t('students.gender.female') }, { value: 'other', label: t('students.gender.other') },
        ] },
        { key: 'admitted', label: t('students.filter.admitted'), type: 'dateRange', fromKey: 'admitted_from', toKey: 'admitted_to' },
        { key: 'has_dues', label: t('students.filter.hasDues'), type: 'boolean', trueLabel: t('students.filter.hasDuesOn') },
        ...(can.archive ? [{ key: 'archived', label: t('students.filter.archived'), type: 'boolean' as const, trueLabel: t('students.filter.archivedOn') }] : []),
    ];

    const columns: DataListColumn<StudentListRow>[] = [
        {
            key: 'name', header: t('students.col.name'), sortKey: 'name', card: 'title', required: true,
            cell: (s) => (
                <span className="flex min-w-0 items-center gap-3">
                    <Avatar name={s.name} size="sm" />
                    <span className="min-w-0">
                        <span className="block truncate font-medium text-ink">{s.name}</span>
                        <span className="ltr-iso block truncate text-[12px] text-ink-3">{s.admission_no}</span>
                    </span>
                </span>
            ),
            value: (s) => `${s.name} (${s.admission_no})`,
        },
        { key: 'status', header: t('students.col.status'), card: 'badge', cell: (s) => (s.archived ? <Badge tone="danger">{t('students.archived')}</Badge> : s.status ? <StatusPill status={s.status.code} label={pick(s.status)} /> : null), value: (s) => (s.status ? pick(s.status) : '') },
        { key: 'mobile', header: t('students.col.mobile'), card: 'subtitle', cell: (s) => <span className="ltr-iso tabular-nums">{s.mobile ?? '—'}</span>, value: (s) => s.mobile },
        { key: 'branch', header: t('students.col.branch'), show: 'lg', cell: (s) => <Badge>{s.branch}</Badge>, value: (s) => s.branch_name },
        { key: 'district', header: t('students.col.district'), show: 'xl', cell: (s) => (s.district ? pick(s.district) : '—') },
        { key: 'admitted_on', header: t('students.col.admitted'), sortKey: 'admitted_on', cell: (s) => formatDate(s.admitted_on), value: (s) => s.admitted_on },
        { key: 'dues', header: t('students.col.dues'), align: 'end', cell: (s) => (Number(s.dues) > 0 ? <span className="font-medium text-danger tabular-nums">{formatMoney(s.dues)}</span> : <span className="text-ink-3">—</span>), value: (s) => s.dues, total: (s) => s.dues },
    ];

    return (
        <AppLayout
            title={t('students.title')}
            subtitle={teacher_only ? t('students.teacherOnly') : t('students.subtitle', { n: students.meta.total })}
            actions={can.create ? <LinkButton href="/students/create" variant="primary" icon={<UserPlus className="size-4" aria-hidden />}>{t('students.new')}</LinkButton> : null}
        >
            <DataList
                key={listKey}
                id="students"
                title={t('students.title')}
                list={list}
                rows={students.data}
                meta={students.meta}
                rowKey={(s) => s.uuid}
                rowHref={(s) => `/students/${s.uuid}`}
                searchKey="q" quickKey="status"
                searchPlaceholder={t('students.searchHint')}
                filters={filters}
                columns={columns}
                rowActions={(s) => [
                    { key: 'open', label: t('common.view'), href: `/students/${s.uuid}` },
                    { key: 'edit', label: t('common.edit'), href: `/students/${s.uuid}/edit`, hidden: s.archived || !can.update },
                    { key: 'status', label: t('students.status.change'), icon: <BadgeCheck className="size-4" aria-hidden />, onClick: () => setTarget({ ids: [s.uuid] }), hidden: s.archived || !can.lifecycle },
                ]}
                selectAllLimit={can.lifecycle ? 200 : undefined}
                exports={[
                    ...(can.export ? [{ label: t('students.exportCsv'), onClick: (qs: string) => { window.location.href = `/students/export${qs ? `?${qs}` : ''}`; } }] : []),
                    { label: t('students.cards.printList'), onClick: (qs: string) => { window.open(`/students/cards${qs ? `?${qs}` : ''}`, '_blank', 'noopener'); } },
                ]}
                bulkActions={(selected, _clear, all) => (<>
                    {can.lifecycle && !selected.every((s) => s.archived) ? (
                        <Button variant="secondary" icon={<BadgeCheck className="size-4" aria-hidden />} data-testid="bulk-status"
                            onClick={() => setTarget(all ?? { ids: selected.map((s) => s.uuid) })}>{t('students.status.change')}</Button>
                    ) : null}
                    {all ? null : <a href={`/students/cards?${selected.map((s) => `ids[]=${encodeURIComponent(s.uuid)}`).join('&')}`} target="_blank" rel="noopener"
                        className={buttonClass('secondary', 'md')} data-testid="bulk-cards">
                        <IdCard className="size-4" aria-hidden />
                        {t('students.cards.printSelected', { n: selected.length })}
                    </a>}
                </>)}
                emptyTitle={t('students.empty')}
                emptyDescription={t('students.emptyHint')}
                emptyAction={can.create ? <LinkButton href="/students/create" variant="primary" icon={<UserPlus className="size-4" aria-hidden />}>{t('students.new')}</LinkButton> : null}
                toolbar={can.export ? (
                    <a href={`/students/export${list.queryString ? `?${list.queryString}` : ''}`} className={buttonClass('ghost', 'md', false, 'max-md:hidden')} data-testid="students-export">
                        <Download className="size-4" aria-hidden />
                        {t('students.export')}
                    </a>
                ) : null}
            />
            <StatusDialog target={target} onClose={() => setTarget(null)} onDone={() => { setTarget(null); setListKey((k) => k + 1); list.reload(); }} />
        </AppLayout>
    );
}
