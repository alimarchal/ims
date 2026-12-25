import { router } from '@inertiajs/react';
import { Award, GraduationCap } from 'lucide-react';
import { Badge, Button, useDialog } from '@/components/ui';
import { DataList, useInertiaList, type FilterDef } from '@/components/datalist';
import { Reasons } from '@/components/certificates/Reasons';
import type { Option, Reason } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Row {
    id: string;
    student: string;
    admission_no: string;
    program: string;
    program_id: string;
    finished_on: string | null;
    ready: boolean;
    reasons: Reason[];
    percent: number | null;
    grade: string | null;
    fees_due: number;
}

/** The server issues at most this many in one go. */
const MAX_AT_ONCE = 50;

export default function EligibleIndex({ rows, options }: { rows: { data: Row[]; meta: PageMeta }; options: { programs: Option[] } }) {
    const { t } = useT();
    const dialog = useDialog();
    const list = useInertiaList({ only: ['rows'] });

    const issue = async (selected: Row[]) => {
        const ready = selected.filter((r) => r.ready);
        if (ready.length === 0) {
            await dialog.alert({ title: t('cert.elig.noneReady'), message: t('cert.elig.noneReadyHint'), tone: 'warning' });
            return;
        }
        if (ready.length > MAX_AT_ONCE) {
            await dialog.alert({ title: t('cert.elig.tooMany', { n: MAX_AT_ONCE }), message: t('cert.elig.tooManyHint', { n: ready.length }), tone: 'warning' });
            return;
        }
        router.get('/certificates/issue', { enrollments: ready.map((r) => r.id) });
    };

    const filters: FilterDef[] = [{ key: 'program', label: t('cert.elig.program'), type: 'multiselect', options: options.programs }];

    return (
        <AppLayout title={t('cert.elig.title')} subtitle={t('cert.elig.subtitle')}>
            <DataList<Row>
                id="cert-eligible"
                title={t('cert.elig.title')}
                list={list}
                rows={rows.data}
                meta={rows.meta}
                rowKey={(r) => r.id}
                searchKey="q"
                searchPlaceholder={t('cert.elig.search')}
                filters={filters}
                emptyTitle={t('cert.elig.empty')}
                emptyDescription={t('cert.elig.emptyHint')}
                bulkActions={(selected, clear) => (
                    <Button variant="primary" size="sm" icon={<Award className="size-4" aria-hidden />} onClick={() => { void issue(selected); clear(); }}>
                        {t('cert.elig.issueSelected')}
                    </Button>
                )}
                columns={[
                    { key: 'student', header: t('cert.elig.student'), required: true, card: 'title', value: (r) => r.student, cell: (r) => (
                        <span className="flex flex-col"><span className="font-medium text-ink">{r.student}</span><span className="ltr-iso text-[12px] text-ink-3">{r.admission_no}</span></span>
                    ) },
                    { key: 'program', header: t('cert.elig.program'), card: 'subtitle', cell: (r) => r.program },
                    { key: 'finished', header: t('cert.elig.finished'), show: 'lg', cell: (r) => (r.finished_on ? <span className="ltr-iso">{formatDate(r.finished_on)}</span> : '-'), value: (r) => r.finished_on ?? '' },
                    { key: 'result', header: t('cert.elig.result'), show: 'lg', align: 'end', cell: (r) => (r.percent === null ? <span className="text-ink-3">-</span> : <span className="inline-flex items-center gap-2"><span className="ltr-iso">{r.percent}%</span><Badge>{r.grade}</Badge></span>), value: (r) => (r.percent === null ? '' : `${r.percent}%`) },
                    { key: 'state', header: t('cert.elig.state'), card: 'badge', cell: (r) => <Reasons ready={r.ready} reasons={r.reasons} />, value: (r) => (r.ready ? 'ready' : r.reasons.map((x) => x.code).join(',')) },
                ]}
                rowActions={(r) => [{ key: 'issue', label: t('cert.elig.issueOne'), icon: <GraduationCap className="size-4" />, disabled: !r.ready, onClick: () => router.get('/certificates/issue', { enrollments: [r.id] }) }]}
            />
        </AppLayout>
    );
}
