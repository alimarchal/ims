import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { Activity, LogIn, ShieldAlert, Users } from 'lucide-react';
import { Badge, Stat } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';
import type { I18nLabel, PageMeta } from '@/types/core';
import { AuditDetails } from '@/pages/Admin/Audit/Details';
import type { AuditRow } from '@/pages/Admin/Audit/types';

type Choice = { value: string } & I18nLabel;

interface Props {
    entries: { data: AuditRow[]; meta: PageMeta };
    tiles: { today: number; users: number; sensitive: number; signins: number };
    options: { users: { value: string; label: string }[]; branches: { value: string; label: string }[]; areas: Choice[]; actions: Choice[]; types: Choice[] };
    today: string;
}

/** Audit log: who changed what and when, in sentences. One group per day; a row opens the before / after details. */
export default function AuditIndex({ entries, tiles, options, today }: Props) {
    const { t, pick, locale } = useT();
    const list = useInertiaList({ only: ['entries'] });
    const [open, setOpen] = useState<AuditRow | null>(null);

    const filters = useMemo<FilterDef[]>(() => {
        const choices = (list: Choice[]) => list.map((c) => ({ value: c.value, label: pick(c) }));
        return [
            { key: 'q', type: 'text', label: t('admin.audit.search') },
            { key: 'date', type: 'dateRange', label: t('admin.audit.date'), fromKey: 'from', toKey: 'to' },
            { key: 'user', type: 'select', label: t('admin.audit.user'), options: [...options.users, { value: 'system', label: t('admin.audit.system') }] },
            { key: 'area', type: 'multiselect', label: t('admin.audit.area'), options: choices(options.areas) },
            { key: 'action', type: 'multiselect', label: t('admin.audit.action'), options: choices(options.actions) },
            { key: 'type', type: 'select', label: t('admin.audit.type'), options: choices(options.types) },
            ...(options.branches.length > 1 ? [{ key: 'branch', type: 'select' as const, label: t('admin.audit.branch'), options: options.branches }] : []),
            { key: 'ip', type: 'text', label: t('admin.audit.ip'), placeholder: '192.168.' },
            { key: 'sensitive', type: 'boolean', label: t('admin.audit.sensitiveOnly') },
        ];
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [options, locale, t, pick]);

    const yesterday = useMemo(() => {
        const d = new Date(`${today}T00:00:00Z`);
        d.setUTCDate(d.getUTCDate() - 1);
        return d.toISOString().slice(0, 10);
    }, [today]);
    const dayLabel = (day: string) => (day === today ? `${t('admin.audit.today')} · ${formatDate(day)}` : day === yesterday ? `${t('admin.audit.yesterday')} · ${formatDate(day)}` : formatDate(day));

    const columns: DataListColumn<AuditRow>[] = [
        {
            key: 'what', header: t('admin.audit.what'), required: true, wrap: true, card: 'title', value: (r) => pick(r.sentence),
            cell: (r) => (
                <span className="flex min-w-64 items-center gap-2 py-1.5 whitespace-normal">
                    <span dir="auto" className="font-medium">{pick(r.sentence)}</span>
                    {r.sensitive ? <ShieldAlert className="size-4 shrink-0 text-danger" aria-label={t('admin.audit.sensitive')} /> : null}
                </span>
            ),
        },
        { key: 'action', header: t('admin.audit.action'), card: 'badge', value: (r) => pick(r.action), cell: (r) => <Badge tone={r.action.tone}>{pick(r.action)}</Badge> },
        {
            key: 'record', header: t('admin.audit.record'), show: 'lg', value: (r) => r.record?.name ?? '',
            cell: (r) => r.record ? (
                <span className="block max-w-64">
                    {r.record.href && r.record.name ? (
                        <Link href={r.record.href} onClick={(e) => e.stopPropagation()} className="relative z-[1] block truncate text-accent hover:underline" dir="auto">{r.record.name}</Link>
                    ) : <span className="block truncate" dir="auto">{r.record.name ?? '—'}</span>}
                    <span className="block text-[12px] text-ink-3">{pick(r.record)}</span>
                </span>
            ) : '—',
        },
        { key: 'who', header: t('admin.audit.user'), value: (r) => r.who ?? t('admin.audit.system'), cell: (r) => r.who ?? <span className="text-ink-3">{t('admin.audit.system')}</span> },
        { key: 'area', header: t('admin.audit.area'), show: 'xl', cell: (r) => <span className="text-ink-2">{pick(r.area)}</span> },
        { key: 'branch', header: t('admin.audit.branch'), show: 'xl', cell: (r) => r.branch ?? <span className="text-ink-3">{t('admin.audit.institute')}</span> },
        { key: 'ip', header: t('admin.audit.ip'), defaultHidden: true, card: 'hidden', cell: (r) => (r.ip ? <span className="ltr-iso">{r.ip}</span> : '—') },
        { key: 'time', header: t('admin.audit.time'), align: 'end', value: (r) => `${r.day} ${r.time}`, cell: (r) => <span className="ltr-iso text-ink-2">{r.time}</span> },
    ];

    const value = (v: string | null) => (v === null ? '—' : v === 'true' ? t('admin.yes') : v === 'false' ? t('admin.no') : v);
    /** On paper: when, who, what happened with every change from old to new, and where. */
    const onPaper: DataListColumn<AuditRow>[] = [
        { key: 'when', header: t('admin.audit.date'), cell: (r) => <>{formatDate(r.day)}<div>{r.time}</div></> },
        { key: 'who', header: t('admin.audit.user'), cell: (r) => <>{r.who ?? t('admin.audit.system')}{r.ip ? <div>{r.ip}</div> : null}</> },
        {
            key: 'what', header: t('admin.audit.what'), cell: (r) => (
                <>
                    {pick(r.sentence)}
                    {r.changes.map((c, i) => <div key={`c${i}`}>{pick(c.field)}: {value(c.old)} → {c.known === false ? t('admin.audit.notRecorded') : value(c.new)}</div>)}
                    {r.facts.map((f, i) => <div key={`f${i}`}>{pick(f.field)}: {value(f.value)}</div>)}
                    {r.note ? <div>{r.note}</div> : null}
                </>
            ),
        },
        { key: 'area', header: t('admin.audit.area'), cell: (r) => <>{pick(r.area)}{r.sensitive ? <div>{t('admin.audit.sensitive')}</div> : null}</> },
        { key: 'branch', header: t('admin.audit.branch'), cell: (r) => r.branch ?? t('admin.audit.institute') },
    ];

    return (
        <AppLayout title={t('core.audit.title')} subtitle={t('core.audit.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}>
            <div className="mb-4 grid grid-cols-2 gap-3 xl:grid-cols-4">
                <Stat label={t('admin.audit.tileToday')} value={formatNumber(tiles.today)} icon={<Activity className="size-4.5" aria-hidden />} />
                <Stat label={t('admin.audit.tileUsers')} value={formatNumber(tiles.users)} icon={<Users className="size-4.5" aria-hidden />} tone="info" />
                <Stat label={t('admin.audit.tileSignins')} value={formatNumber(tiles.signins)} icon={<LogIn className="size-4.5" aria-hidden />} tone="neutral" />
                <Stat label={t('admin.audit.tileSensitive')} value={formatNumber(tiles.sensitive)} hint={t('admin.audit.tileSensitiveHint')} icon={<ShieldAlert className="size-4.5" aria-hidden />} tone={tiles.sensitive > 0 ? 'danger' : 'success'} />
            </div>
            <DataList
                id="audit"
                title={t('core.audit.title')}
                list={list}
                columns={columns}
                rows={entries.data}
                meta={entries.meta}
                rowKey={(r) => String(r.id)}
                filters={filters}
                searchKey="q"
                searchPlaceholder={t('admin.audit.search')}
                onRowClick={setOpen}
                groupBy={(r) => ({ key: r.day, label: dayLabel(r.day) })}
                printAs={{ columns: onPaper, wide: true }}
                exports={[
                    { label: t('admin.audit.exportAll'), onClick: (qs) => window.location.assign(`/admin/audit/export${qs ? `?${qs}` : ''}`) },
                ]}
                emptyTitle={t('core.audit.empty')}
                emptyDescription={t('admin.audit.emptyHint')}
            />
            <AuditDetails row={open} onClose={() => setOpen(null)} />
        </AppLayout>
    );
}
