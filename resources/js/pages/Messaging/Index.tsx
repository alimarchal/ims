import { useMemo, useState } from 'react';
import { router } from '@inertiajs/react';
import { Ban, CheckCheck, ExternalLink, Info, MessageSquare, Plus, RotateCcw, Send } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef, type RowAction } from '@/components/datalist';
import { ChannelBadge, Bubble } from '@/components/messaging/parts';
import { Badge, Button, LinkButton, Modal, StatusPill, useDialog } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, relativeTime } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { usePermission } from '@/lib/permissions';
import type { PageMeta } from '@/types/core';

interface Msg {
    id: string;
    channel: string;
    status: 'queued' | 'sent' | 'failed' | 'skipped';
    to: string | null;
    name: string | null;
    subject: string | null;
    body: string | null;
    template_key: string | null;
    scheduled_at: string | null;
    sent_at: string | null;
    delivered_at: string | null;
    read_at: string | null;
    created_at: string | null;
    attempts: number;
    error: string | null;
    automated: boolean;
    wa_link: string | null;
}

interface Props {
    messages: { data: Msg[]; meta: PageMeta };
    counts: Record<'queued' | 'sent' | 'failed' | 'skipped', number>;
    templates: { key: string; label: { en: string; ur: string } }[];
    whatsapp_mode: string;
    can: { send: boolean; settings: boolean };
}

const TILES: { key: 'queued' | 'sent' | 'failed' | 'skipped'; tone: string }[] = [
    { key: 'queued', tone: 'text-warning' },
    { key: 'sent', tone: 'text-success' },
    { key: 'failed', tone: 'text-danger' },
    { key: 'skipped', tone: 'text-ink-2' },
];

export default function MessagesIndex({ messages, counts, templates, whatsapp_mode, can }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const { can: has } = usePermission();
    const list = useInertiaList({ only: ['messages', 'counts'], defaults: { sort: '-created_at' } });
    const [open, setOpen] = useState<Msg | null>(null);
    const [busy, setBusy] = useState(false);
    const linkMode = whatsapp_mode === 'link';
    const waWaiting = messages.data.filter((m) => m.wa_link).length;

    const post = (m: Msg, action: 'resend' | 'cancel' | 'mark-sent' | 'send-now') => {
        setBusy(true);
        router.post(`/messages/${m.id}/${action}`, {}, { preserveScroll: true, only: ['messages', 'counts', 'flash'], onFinish: () => { setBusy(false); setOpen(null); } });
    };

    const confirmCancel = async (m: Msg) => {
        const r = await dialog.confirm({ title: t('messaging.confirm.cancelTitle'), description: t('messaging.confirm.cancelBody'), confirmLabel: t('messaging.confirm.cancelYes'), danger: true });
        if (r.confirmed) post(m, 'cancel');
    };
    const confirmSent = async (m: Msg) => {
        const r = await dialog.confirm({ title: t('messaging.confirm.markTitle'), description: t('messaging.confirm.markBody'), confirmLabel: t('messaging.confirm.markYes') });
        if (r.confirmed) post(m, 'mark-sent');
    };
    const openWa = (m: Msg) => {
        if (m.wa_link) window.open(m.wa_link, '_blank', 'noopener,noreferrer');
    };

    const actions = (m: Msg): RowAction[] =>
        [
            { key: 'view', label: t('messaging.action.view'), onClick: () => setOpen(m) },
            { key: 'wa', label: t('messaging.action.openWhatsapp'), icon: <ExternalLink className="size-4" />, onClick: () => openWa(m), hidden: !m.wa_link },
            { key: 'sent', label: t('messaging.action.markSent'), icon: <CheckCheck className="size-4" />, onClick: () => void confirmSent(m), hidden: !m.wa_link || !can.send },
            { key: 'now', label: t('messaging.action.sendNow'), icon: <Send className="size-4" />, onClick: () => post(m, 'send-now'), hidden: m.status !== 'queued' || m.channel === 'whatsapp' && linkMode || !can.send },
            { key: 'resend', label: t('messaging.action.resend'), icon: <RotateCcw className="size-4" />, onClick: () => post(m, 'resend'), hidden: m.status !== 'failed' || !can.send },
            { key: 'cancel', label: t('messaging.action.cancel'), icon: <Ban className="size-4" />, onClick: () => void confirmCancel(m), danger: true, hidden: m.status !== 'queued' || !can.send },
        ].filter((a) => !('hidden' in a && a.hidden));

    const columns: DataListColumn<Msg>[] = [
        { key: 'name', header: t('messaging.col.recipient'), card: 'title', required: true, cell: (m) => (
            <div className="min-w-0">
                <p className="truncate font-medium">{m.name ?? '-'}</p>
                <p className="ltr-iso truncate text-[12px] text-ink-3" dir="ltr">{m.to ?? t('messaging.noConsent')}</p>
            </div>
        ), value: (m) => `${m.name ?? ''} ${m.to ?? ''}` },
        { key: 'channel', header: t('messaging.col.channel'), card: 'subtitle', cell: (m) => <ChannelBadge channel={m.channel} />, value: (m) => m.channel },
        { key: 'message', header: t('messaging.col.message'), card: 'meta', wrap: true, show: 'lg', cell: (m) => <span className="line-clamp-2 max-w-[28rem] text-[13px] text-ink-2" dir="auto">{m.subject ? `${m.subject}: ` : ''}{m.body ?? m.error ?? ''}</span>, value: (m) => m.body ?? '' },
        { key: 'type', header: t('messaging.col.type'), card: 'hidden', show: 'xl', cell: (m) => (m.template_key ? <span className="text-[12px] text-ink-2">{labelOf(templates, m.template_key, pick)}</span> : null), value: (m) => m.template_key ?? '' },
        { key: 'status', header: t('messaging.col.status'), card: 'badge', sortKey: 'status', cell: (m) => (
            <div className="flex flex-col items-start gap-1">
                <StatusPill status={m.status} />
                {m.read_at ? <span className="text-[11px] text-success">{t('messaging.read')}</span> : m.delivered_at ? <span className="text-[11px] text-ink-3">{t('messaging.delivered')}</span> : null}
            </div>
        ), value: (m) => m.status },
        { key: 'when', header: t('messaging.col.when'), card: 'meta', sortKey: 'created_at', cell: (m) => <span className="text-[13px] text-ink-2" title={formatDate(m.created_at, true)} data-print={formatDate(m.created_at, true)}>{m.created_at ? relativeTime(m.created_at) : ''}</span>, value: (m) => m.created_at ?? '' },
    ];

    const filters: FilterDef[] = useMemo(() => [
        { key: 'status', label: t('messaging.filters.status'), type: 'multiselect', options: (['queued', 'sent', 'failed', 'skipped'] as const).map((s) => ({ value: s, label: t(`messaging.tile.${s}` as MessageKey) })) },
        { key: 'channel', label: t('messaging.filters.channel'), type: 'multiselect', options: (['whatsapp', 'email', 'sms'] as const).map((c) => ({ value: c, label: t(`messaging.channel.${c}` as MessageKey) })) },
        { key: 'template_key', label: t('messaging.filters.template'), type: 'select', options: templates.map((x) => ({ value: x.key, label: pick(x.label) })) },
        { key: 'created', label: t('messaging.filters.created'), type: 'dateRange', fromKey: 'created_from', toKey: 'created_to' },
        { key: 'q', label: t('messaging.search'), type: 'text' },
    ], [t, templates, pick]);

    const active = list.query.filters.status;

    return (
        <AppLayout
            title={t('messaging.title')}
            subtitle={t('messaging.subtitle')}
            actions={has('messages.send') ? <LinkButton href="/messages/compose" variant="primary" icon={<Plus className="size-4" />}>{t('messaging.new')}</LinkButton> : undefined}
        >
            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                {TILES.map((tile) => (
                    <button
                        key={tile.key}
                        type="button"
                        onClick={() => list.setFilters(active === tile.key ? {} : { status: tile.key })}
                        aria-pressed={active === tile.key}
                        className={cn('rounded-[16px] border border-line bg-surface p-3.5 text-start shadow-[var(--shadow-xs)] transition hover:bg-hover', active === tile.key && 'ring-2 ring-accent')}
                    >
                        <p className="text-[12px] text-ink-3">{t(`messaging.tile.${tile.key}` as MessageKey)}</p>
                        <p className={cn('mt-0.5 text-[26px] leading-none font-bold tabular-nums', tile.tone)}>{counts[tile.key]}</p>
                    </button>
                ))}
            </div>

            {linkMode && (counts.queued > 0 || waWaiting > 0) ? (
                <div className="mb-4 flex items-start gap-3 rounded-[16px] bg-info-soft p-3.5 text-[13px] text-ink-2" role="note">
                    <Info className="mt-0.5 size-4 shrink-0 text-info" aria-hidden />
                    <p>{t('messaging.linkMode')} {waWaiting ? t('messaging.linkModeWaiting', { n: waWaiting }) : ''}</p>
                </div>
            ) : null}

            <DataList
                id="messages"
                title={t('messaging.title')}
                list={list}
                rows={messages.data}
                meta={messages.meta}
                rowKey={(m) => m.id}
                onRowClick={(m) => setOpen(m)}
                searchKey="q" quickKey="status"
                searchPlaceholder={t('messaging.search')}
                filters={filters}
                columns={columns}
                rowActions={actions}
                emptyTitle={t('messaging.empty')}
                emptyDescription={t('messaging.emptyHint')}
            />

            <Modal
                open={open !== null}
                onClose={() => setOpen(null)}
                title={open?.name ?? t('messaging.title')}
                description={open ? <span className="inline-flex items-center gap-2"><ChannelBadge channel={open.channel} /><StatusPill status={open.status} /></span> : undefined}
                size="md"
                footer={open ? (
                    <div className="flex flex-wrap justify-end gap-2">
                        {open.wa_link ? <Button variant="primary" icon={<ExternalLink className="size-4" />} onClick={() => openWa(open)}>{t('messaging.action.openWhatsapp')}</Button> : null}
                        {open.wa_link && can.send ? <Button variant="tinted" loading={busy} onClick={() => void confirmSent(open)}>{t('messaging.action.markSent')}</Button> : null}
                        {open.status === 'failed' && can.send ? <Button variant="tinted" loading={busy} icon={<RotateCcw className="size-4" />} onClick={() => post(open, 'resend')}>{t('messaging.action.resend')}</Button> : null}
                        {open.status === 'queued' && !(open.channel === 'whatsapp' && linkMode) && can.send ? <Button variant="tinted" loading={busy} icon={<Send className="size-4" />} onClick={() => post(open, 'send-now')}>{t('messaging.action.sendNow')}</Button> : null}
                        {open.status === 'queued' && can.send ? <Button variant="danger-ghost" onClick={() => void confirmCancel(open)}>{t('messaging.action.cancel')}</Button> : null}
                    </div>
                ) : undefined}
            >
                {open ? (
                    <div className="flex flex-col gap-3">
                        {open.body ? <Bubble text={open.body} subject={open.subject} tone={open.channel === 'email' ? 'email' : open.channel === 'sms' ? 'sms' : 'wa'} /> : <Badge tone="neutral" icon={<MessageSquare className="size-3.5" />}>{open.error ?? t('messaging.noConsent')}</Badge>}
                        <dl className="grid grid-cols-[auto_1fr] gap-x-4 gap-y-1.5 text-[13px]">
                            <dt className="text-ink-3">{t('messaging.to')}</dt><dd className="ltr-iso" dir="ltr">{open.to ?? '-'}</dd>
                            <dt className="text-ink-3">{t('messaging.createdAt')}</dt><dd>{formatDate(open.created_at, true)}</dd>
                            {open.status === 'queued' && open.scheduled_at ? (<><dt className="text-ink-3">{t('messaging.scheduled')}</dt><dd>{formatDate(open.scheduled_at, true)}</dd></>) : null}
                            {open.sent_at ? (<><dt className="text-ink-3">{t('messaging.sentAt')}</dt><dd>{formatDate(open.sent_at, true)}</dd></>) : null}
                            {open.delivered_at ? (<><dt className="text-ink-3">{t('messaging.delivered')}</dt><dd>{formatDate(open.delivered_at, true)}</dd></>) : null}
                            {open.read_at ? (<><dt className="text-ink-3">{t('messaging.read')}</dt><dd>{formatDate(open.read_at, true)}</dd></>) : null}
                            <dt className="text-ink-3">{t('messaging.col.type')}</dt><dd>{open.automated ? t('messaging.automated') : t('messaging.manual')}</dd>
                            {open.attempts > 0 ? (<><dt className="text-ink-3">{t('messaging.attempts')}</dt><dd>{open.attempts}</dd></>) : null}
                            {open.error && open.body ? (<><dt className="text-ink-3">{t('messaging.error')}</dt><dd className="text-danger">{open.error}</dd></>) : null}
                        </dl>
                    </div>
                ) : null}
            </Modal>
        </AppLayout>
    );
}

function labelOf(templates: Props['templates'], key: string, pick: (l: { en: string; ur: string }) => string): string {
    const f = templates.find((x) => x.key === key);
    return f ? pick(f.label) : key.replace(/_/g, ' ');
}
