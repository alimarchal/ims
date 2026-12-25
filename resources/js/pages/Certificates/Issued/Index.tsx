import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { Ban, Download, Printer, RefreshCw, ShieldCheck, Award } from 'lucide-react';
import { Badge, StatusPill, useDialog } from '@/components/ui';
import { DataList, useInertiaList, type FilterDef } from '@/components/datalist';
import { PdfPreview } from '@/components/print';
import { ReissueDialog, type ReissueTarget } from '@/components/certificates/ReissueDialog';
import type { Option } from '@/components/certificates/types';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';
import { LinkButton } from '@/components/ui';

interface Row {
    id: string;
    kind: string;
    kind_label: string | null;
    serial: string;
    code: string;
    holder: string;
    admission_no: string | null;
    program: string;
    issued_on: string;
    grade: string | null;
    template: string | null;
    language: string;
    bw: boolean;
    branch: string | null;
    issued_by: string | null;
    revoked_at: string | null;
    revoke_reason: string | null;
    revoked_by: string | null;
}

interface Props {
    issues: { data: Row[]; meta: PageMeta };
    templates: Option[];
    can: { issue: boolean; revoke: boolean };
}

export default function IssuedIndex({ issues, templates, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const list = useInertiaList({ only: ['issues'], defaults: { sort: '-issued_on' } });
    const [pdf, setPdf] = useState<Row | null>(null);
    const [reissue, setReissue] = useState<ReissueTarget | null>(null);

    const revoke = async (r: Row) => {
        const res = await dialog.confirm({
            title: t('cert.issued.revokeTitle', { serial: r.serial }),
            description: t('cert.issued.revokeBody'),
            confirmLabel: t('cert.issued.revoke'),
            danger: true,
            reason: { label: t('cert.issued.reason'), required: true, minLength: 3 },
        });
        if (res.confirmed) router.post(`/certificates/${r.id}/revoke`, { reason: res.reason }, { preserveScroll: true });
    };

    const filters: FilterDef[] = [
        { key: 'status', label: t('cert.issued.status'), type: 'select', options: [{ value: 'valid', label: t('status.valid') }, { value: 'revoked', label: t('status.revoked') }] },
        { key: 'template', label: t('cert.issue.design'), type: 'select', options: templates },
        { key: 'date', label: t('cert.issued.issuedOn'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
    ];

    return (
        <AppLayout
            title={t('cert.issued.title')}
            subtitle={t('cert.issued.subtitle')}
            actions={can.issue ? <LinkButton href="/certificates/eligible" variant="primary">{t('cert.issued.new')}</LinkButton> : null}
        >
            {can.issue ? (
                <Link href="/certificates/special" className="mb-4 flex items-center gap-3 rounded-2xl bg-surface p-4 shadow-[var(--shadow-xs)] transition hover:shadow-[var(--shadow-md)]">
                    <span className="flex size-11 items-center justify-center rounded-xl bg-accent-soft text-accent"><Award className="size-5" aria-hidden /></span>
                    <span className="min-w-0 flex-1">
                        <span className="block font-medium text-ink">{t('cert.sp.card')}</span>
                        <span className="block text-[13px] text-ink-3">{t('cert.sp.cardHint')}</span>
                    </span>
                </Link>
            ) : null}
            <DataList<Row>
                id="cert-issued"
                title={t('cert.issued.title')}
                list={list}
                rows={issues.data}
                meta={issues.meta}
                rowKey={(r) => r.id}
                onRowClick={(r) => r.revoked_at === null && setPdf(r)}
                searchKey="q"
                quickKey="status"
                searchPlaceholder={t('cert.issued.search')}
                filters={filters}
                emptyTitle={t('cert.issued.empty')}
                emptyDescription={t('cert.issued.emptyHint')}
                columns={[
                    { key: 'serial', header: t('cert.issued.serial'), required: true, sortKey: 'serial', card: 'subtitle', cell: (r) => <span className="ltr-iso font-medium">{r.serial}</span>, value: (r) => r.serial },
                    { key: 'holder', header: t('cert.issued.holder'), card: 'title', cell: (r) => (
                        <span className="flex flex-col"><span className="font-medium text-ink">{r.holder}</span>{r.admission_no ? <span className="ltr-iso text-[12px] text-ink-3">{r.admission_no}</span> : null}</span>
                    ), value: (r) => r.holder },
                    { key: 'program', header: t('cert.issued.program'), show: 'lg', cell: (r) => (r.kind_label ? <span>{r.program} <Badge>{r.kind_label}</Badge></span> : r.program) },
                    { key: 'issued_on', header: t('cert.issued.issuedOn'), sortKey: 'issued_on', cell: (r) => <span className="ltr-iso">{formatDate(r.issued_on)}</span>, value: (r) => r.issued_on },
                    { key: 'grade', header: t('cert.issued.grade'), show: 'xl', cell: (r) => r.grade ?? '-' },
                    { key: 'code', header: t('cert.issued.code'), show: 'xl', defaultHidden: true, cell: (r) => <span className="ltr-iso font-mono text-[13px]">{r.code}</span> },
                    { key: 'by', header: t('cert.issued.by'), show: 'xl', defaultHidden: true, cell: (r) => r.issued_by ?? '-' },
                    { key: 'status', header: t('cert.issued.status'), card: 'badge', cell: (r) => <StatusPill status={r.revoked_at ? 'revoked' : 'valid'} />, value: (r) => (r.revoked_at ? 'revoked' : 'valid') },
                ]}
                rowActions={(r) => [
                    { key: 'print', label: t('cert.issued.print'), icon: <Printer className="size-4" />, hidden: r.revoked_at !== null, onClick: () => setPdf(r) },
                    { key: 'download', label: t('print.download'), icon: <Download className="size-4" />, hidden: r.revoked_at !== null, onClick: () => window.open(`/certificates/${r.id}/pdf?download=1`, '_blank') },
                    { key: 'bw', label: t('print.bw'), icon: <Printer className="size-4" />, hidden: r.revoked_at !== null, onClick: () => window.open(`/certificates/${r.id}/pdf?bw=1`, '_blank') },
                    { key: 'verify', label: t('cert.issued.checkPage'), icon: <ShieldCheck className="size-4" />, onClick: () => window.open(`/c/${r.code}`, '_blank') },
                    { key: 'reissue', label: t('cert.issued.reissue'), icon: <RefreshCw className="size-4" />, hidden: !(can.issue && can.revoke) || r.kind !== 'completion', onClick: () => setReissue({ id: r.id, serial: r.serial, holder: r.holder, template: r.template, language: r.language, bw: r.bw }) },
                    { key: 'revoke', label: t('cert.issued.revoke'), icon: <Ban className="size-4" />, danger: true, hidden: !can.revoke || r.revoked_at !== null, onClick: () => void revoke(r) },
                ]}
            />
            <PdfPreview open={pdf !== null} onClose={() => setPdf(null)} title={pdf ? `${pdf.serial} · ${pdf.holder}` : ''} src={pdf ? `/certificates/${pdf.id}/pdf` : null} downloadName={pdf ? `${pdf.serial}.pdf` : undefined} />
            <ReissueDialog target={reissue} templates={templates} onClose={() => setReissue(null)} />
        </AppLayout>
    );
}
