import { useMemo } from 'react';
import { router } from '@inertiajs/react';
import { Link2, Settings2 } from 'lucide-react';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Badge, LinkButton, SegmentedControl } from '@/components/ui';
import { StateBadge } from '@/components/online/StateBadge';
import { Phone, Tile } from '@/components/crm/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, relativeTime } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Reg { id: string; reference: string; name: string; mobile: string; program: string | null; status: string; source: string | null; coupon: string | null; received: string; known_student: boolean }
interface Booking { id: string; reference: string; name: string; mobile: string; purpose: string; starts_at: string | null; status: string; source: string | null; received: string }
type Opt = { value: string; label: string };
interface Props {
    tab: 'registrations' | 'bookings';
    registrations: { data: Reg[]; meta: PageMeta } | null;
    bookings: { data: Booking[]; meta: PageMeta } | null;
    counts: Record<string, number>;
    options: { programs: Opt[]; links: Opt[]; branches: Opt[] };
    can: { settings: boolean };
}

const TILE_TONE: Record<string, string> = { pending: 'text-warning', approved: 'text-success', rejected: 'text-danger' };

export default function Inbox({ tab, registrations, bookings, counts, options, can }: Props) {
    const { t } = useT();
    const list = useInertiaList({ only: ['registrations', 'bookings', 'counts'], defaults: { sort: '-created_at' } });
    const active = list.query.filters.status;

    const regColumns: DataListColumn<Reg>[] = [
        { key: 'name', header: t('online.col.name'), card: 'title', required: true, sortKey: 'name', cell: (r) => <span className="font-medium" dir="auto">{r.name}</span>, value: (r) => r.name },
        { key: 'mobile', header: t('online.col.mobile'), card: 'subtitle', cell: (r) => <span className="inline-flex items-center gap-2"><Phone value={r.mobile} />{r.known_student ? <Badge tone="info">{t('online.knownStudent')}</Badge> : null}</span>, value: (r) => r.mobile },
        { key: 'status', header: t('online.col.status'), card: 'badge', sortKey: 'status', cell: (r) => <StateBadge status={r.status} />, value: (r) => r.status },
        { key: 'program', header: t('online.col.program'), card: 'meta', show: 'lg', cell: (r) => <span className="text-[13px] text-ink-2">{r.program ?? '-'}</span>, value: (r) => r.program ?? '' },
        { key: 'source', header: t('online.col.source'), card: 'meta', show: 'xl', cell: (r) => <span className="text-[13px] text-ink-2">{r.source ?? '-'}{r.coupon ? <span className="ms-1.5 ltr-iso font-mono text-[12px] text-accent">{r.coupon}</span> : null}</span>, value: (r) => r.source ?? '' },
        { key: 'reference', header: t('online.col.reference'), card: 'meta', show: 'lg', cell: (r) => <span className="ltr-iso font-mono text-[13px] text-ink-2">{r.reference}</span>, value: (r) => r.reference },
        { key: 'received', header: t('online.col.received'), card: 'meta', sortKey: 'created_at', cell: (r) => <span className="text-[13px] text-ink-3" title={formatDate(r.received, true)} data-print={formatDate(r.received, true)}>{relativeTime(r.received)}</span>, value: (r) => r.received },
    ];

    const bookColumns: DataListColumn<Booking>[] = [
        { key: 'name', header: t('online.col.name'), card: 'title', required: true, cell: (b) => <span className="font-medium" dir="auto">{b.name}</span>, value: (b) => b.name },
        { key: 'mobile', header: t('online.col.mobile'), card: 'subtitle', cell: (b) => <Phone value={b.mobile} />, value: (b) => b.mobile },
        { key: 'when', header: t('online.col.when'), card: 'meta', cell: (b) => <span className="text-[13px] tabular-nums">{b.starts_at ? formatDate(b.starts_at.replace(' ', 'T'), true) : '-'}</span>, value: (b) => b.starts_at ?? '' },
        { key: 'purpose', header: t('online.col.purpose'), card: 'meta', cell: (b) => <span className="text-[13px] text-ink-2">{t(`online.purpose.${b.purpose}` as MessageKey)}</span>, value: (b) => b.purpose },
        { key: 'status', header: t('online.col.status'), card: 'badge', cell: (b) => <StateBadge status={b.status} />, value: (b) => b.status },
        { key: 'reference', header: t('online.col.reference'), card: 'meta', show: 'lg', cell: (b) => <span className="ltr-iso font-mono text-[13px] text-ink-2">{b.reference}</span>, value: (b) => b.reference },
        { key: 'source', header: t('online.col.source'), card: 'meta', show: 'xl', cell: (b) => <span className="text-[13px] text-ink-2">{b.source ?? '-'}</span>, value: (b) => b.source ?? '' },
    ];

    const regFilters: FilterDef[] = useMemo(() => [
        { key: 'status', label: t('online.col.status'), type: 'multiselect', options: ['pending', 'approved', 'rejected'].map((s) => ({ value: s, label: t(`online.state.${s}` as MessageKey) })) },
        { key: 'program_id', label: t('online.col.program'), type: 'select', options: options.programs },
        { key: 'link_id', label: t('online.col.link'), type: 'select', options: options.links },
        ...(options.branches.length ? [{ key: 'branch_id', label: t('online.col.branch'), type: 'select' as const, options: options.branches }] : []),
        { key: 'created', label: t('online.col.created'), type: 'dateRange', fromKey: 'created_from', toKey: 'created_to' },
    ], [t, options]);

    const bookFilters: FilterDef[] = useMemo(() => [
        { key: 'status', label: t('online.col.status'), type: 'multiselect', options: ['scheduled', 'done', 'no_show', 'cancelled'].map((s) => ({ value: s, label: t(`online.state.${s}` as MessageKey) })) },
        { key: 'purpose', label: t('online.col.purpose'), type: 'select', options: ['counselling', 'demo_class', 'admission', 'test'].map((p) => ({ value: p, label: t(`online.purpose.${p}` as MessageKey) })) },
        { key: 'link_id', label: t('online.col.link'), type: 'select', options: options.links },
        { key: 'created', label: t('online.col.created'), type: 'dateRange', fromKey: 'created_from', toKey: 'created_to' },
    ], [t, options]);

    return (
        <AppLayout
            title={t('online.inbox.title')}
            subtitle={t('online.inbox.subtitle')}
            actions={can.settings ? (
                <div className="flex gap-2">
                    <LinkButton href="/online/links" variant="secondary" icon={<Link2 className="size-4" />}>{t('online.inbox.links')}</LinkButton>
                    <LinkButton href="/online/settings" variant="secondary" icon={<Settings2 className="size-4" />}>{t('online.inbox.settings')}</LinkButton>
                </div>
            ) : undefined}
        >
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <SegmentedControl label={t('online.inbox.title')} value={tab} onChange={(v) => router.get('/online', v === 'bookings' ? { tab: 'bookings' } : {}, { preserveState: false })}
                    options={[{ value: 'registrations', label: t('online.inbox.registrations') }, { value: 'bookings', label: t('online.inbox.bookings') }]} />
            </div>

            {tab === 'registrations' && registrations ? (
                <>
                    <div className="mb-4 grid grid-cols-3 gap-3 sm:max-w-xl">
                        {(['pending', 'approved', 'rejected'] as const).map((s) => (
                            <Tile key={s} label={t(`online.state.${s}`)} value={counts[s] ?? 0} tone={TILE_TONE[s]} active={active === s} onClick={() => list.setFilters(active === s ? {} : { status: s })} />
                        ))}
                    </div>
                    <DataList id="online-registrations" title={t('online.inbox.registrations')} list={list} rows={registrations.data} meta={registrations.meta} rowKey={(r) => r.id}
                        rowHref={(r) => `/online/${r.id}`} searchKey="q" quickKey="status" searchPlaceholder={t('online.inbox.search')} filters={regFilters} columns={regColumns}
                        emptyTitle={t('online.inbox.empty')} emptyDescription={t('online.inbox.emptyHint')} />
                </>
            ) : null}

            {tab === 'bookings' && bookings ? (
                <DataList id="online-bookings" title={t('online.inbox.bookings')} list={list} rows={bookings.data} meta={bookings.meta} rowKey={(b) => b.id}
                    rowHref={(b) => `/crm/appointments${b.starts_at ? `?date=${b.starts_at.slice(0, 10)}` : ''}`} searchKey="q" quickKey="status" searchPlaceholder={t('online.inbox.search')} filters={bookFilters} columns={bookColumns}
                    emptyTitle={t('online.inbox.bookingsEmpty')} />
            ) : null}
        </AppLayout>
    );
}
