import { useState } from 'react';
import { usePage } from '@inertiajs/react';
import { ClipboardCheck, Lock, Pencil } from 'lucide-react';
import { Badge, StatusPill } from '@/components/ui';
import { DataList, useInertiaList, type FilterDef } from '@/components/datalist';
import { MarksSheet } from '@/components/certificates/MarksSheet';
import type { CourseResult, Option } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Row {
    id: string;
    student: string;
    admission_no: string;
    program: string;
    course: string;
    teacher: string | null;
    status: string;
    starts_on: string;
    ends_on: string;
    result: CourseResult | null;
    locked: boolean;
}

interface Props {
    items: { data: Row[]; meta: PageMeta };
    options: { courses: Option[] };
    can: { enter: boolean };
}

export default function MarksIndex({ items, options, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['items'], defaults: { sort: '-starts_on' } });
    const [open, setOpen] = useState<string | null>(new URLSearchParams(usePage().url.split('?')[1]).get('item')); // ?item= : opened from "My classes"

    const filters: FilterDef[] = [
        { key: 'status', label: t('cert.marks.status'), type: 'multiselect', options: ['planned', 'running', 'done', 'skipped'].map((s) => ({ value: s, label: t(`status.${s}` as 'status.done') })) },
        { key: 'course', label: t('cert.marks.course'), type: 'multiselect', options: options.courses },
        { key: 'marks', label: t('cert.marks.marksFilter'), type: 'select', options: [{ value: 'none', label: t('cert.marks.noMarks') }, { value: 'entered', label: t('cert.marks.hasMarks') }] },
        { key: 'range', label: t('cert.marks.period'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
    ];

    return (
        <AppLayout title={t('cert.marks.title')} subtitle={t('cert.marks.subtitle')}>
            <DataList<Row>
                id="cert-marks"
                title={t('cert.marks.title')}
                list={list}
                rows={items.data}
                meta={items.meta}
                rowKey={(r) => r.id}
                onRowClick={(r) => setOpen(r.id)}
                searchKey="q"
                quickKey="marks"
                searchPlaceholder={t('cert.marks.search')}
                filters={filters}
                emptyTitle={t('cert.marks.empty')}
                emptyDescription={t('cert.marks.emptyHint')}
                columns={[
                    { key: 'student', header: t('cert.marks.student'), required: true, card: 'title', cell: (r) => (
                        <span className="flex flex-col"><span className="font-medium text-ink">{r.student}</span><span className="ltr-iso text-[12px] text-ink-3">{r.admission_no}</span></span>
                    ), value: (r) => r.student },
                    { key: 'course', wrap: true, header: t('cert.marks.course'), card: 'subtitle', cell: (r) => r.course },
                    { key: 'program', wrap: true, header: t('cert.marks.program'), show: 'xl', cell: (r) => r.program, card: 'hidden' },
                    { key: 'teacher', header: t('cert.marks.teacher'), show: 'lg', cell: (r) => r.teacher ?? '-' },
                    { key: 'status', header: t('cert.marks.status'), card: 'badge', cell: (r) => <StatusPill status={r.status} />, value: (r) => r.status },
                    { key: 'dates', header: t('cert.marks.period'), show: 'lg', sortKey: 'starts_on', cell: (r) => <span className="block max-md:whitespace-normal"><bdi>{formatDate(r.starts_on)}</bdi> – <bdi>{formatDate(r.ends_on)}</bdi></span>, value: (r) => `${r.starts_on} - ${r.ends_on}` },
                    { key: 'result', header: t('cert.marks.result'), align: 'end', cell: (r) => (r.result ? (
                        <span className="inline-flex items-center gap-2">
                            <span className="ltr-iso">{r.result.percent}%</span>
                            <Badge tone={r.result.passed ? 'success' : 'danger'}>{r.result.grade}</Badge>
                        </span>
                    ) : <span className="text-ink-3">-</span>), value: (r) => (r.result ? `${r.result.percent}% ${r.result.grade}` : '') },
                ]}
                rowActions={(r) => [{ key: 'marks', label: can.enter && !r.locked ? t('cert.marks.enter') : t('cert.marks.view'), icon: r.locked ? <Lock className="size-4" /> : can.enter ? <Pencil className="size-4" /> : <ClipboardCheck className="size-4" />, onClick: () => setOpen(r.id) }]}
            />
            <MarksSheet itemId={open} canEnter={can.enter} onClose={() => setOpen(null)} />
        </AppLayout>
    );
}
