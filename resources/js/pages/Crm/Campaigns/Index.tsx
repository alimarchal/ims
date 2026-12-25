import { Link } from '@inertiajs/react';
import { Megaphone, Plus, SearchX } from 'lucide-react';
import { FilterBar, useInertiaList, type FilterDef } from '@/components/datalist';
import { Button, Card, EmptyState, LinkButton, Pagination } from '@/components/ui';
import { CampaignStatus, ChannelBadge } from '@/components/crm/campaign-parts';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Row {
    id: string; name: string; status: string; channels: string[]; scheduled_at: string | null; started_at: string | null; created_at: string; by: string | null;
    stats: { queued: number; sent: number; failed: number; skipped: number };
}

export default function CampaignsIndex({ campaigns, whatsapp_mode }: { campaigns: { data: Row[]; meta: PageMeta }; whatsapp_mode: string }) {
    const { t } = useT();
    const list = useInertiaList({ only: ['campaigns'] });
    const filtered = Object.keys(list.query.filters).length > 0;
    const filters: FilterDef[] = [
        { key: 'status', label: t('crm.campaigns.status'), type: 'multiselect', options: ['draft', 'scheduled', 'running', 'done', 'cancelled', 'failed'].map((s) => ({ value: s, label: t(`crm.campaign.status.${s}` as MessageKey) })) },
        { key: 'channel', label: t('crm.campaigns.channel'), type: 'select', options: ['whatsapp', 'sms', 'email'].map((c) => ({ value: c, label: t(`crm.channel.${c}` as MessageKey) })) },
        { key: 'created', label: t('crm.campaigns.created'), type: 'dateRange', fromKey: 'from', toKey: 'to' },
    ];
    return (
        <AppLayout title={t('crm.campaigns.title')} subtitle={t('crm.campaigns.subtitle')}
            actions={<>
                <PagePrint title={t('crm.campaigns.title')} filters={filters} values={list.query.filters} disabled={campaigns.data.length === 0}
                    sections={async () => [section((await list.fetchAll?.(campaigns.data, campaigns.meta, 3000)) ?? campaigns.data, [
                        { header: t('crm.campaigns.title'), text: (c) => c.name }, { header: t('crm.campaigns.status'), text: (c) => t(`crm.campaign.status.${c.status}` as MessageKey) },
                        { header: t('crm.campaigns.channel'), text: (c) => c.channels.map((ch) => t(`crm.channel.${ch}` as MessageKey)).join(', ') },
                        { header: t('crm.campaigns.created'), text: (c) => `${formatDate(c.started_at ?? c.scheduled_at ?? c.created_at, true)}${c.by ? `\n${c.by}` : ''}` },
                        ...(['queued', 'sent', 'failed', 'skipped'] as const).map((k) => ({ header: t(`crm.report.${k}` as MessageKey), end: true, text: (c: Row) => c.stats[k] })),
                    ])]} />
                <LinkButton href="/crm/campaigns/create" variant="primary" icon={<Plus className="size-4" />}>{t('crm.campaign.new')}</LinkButton>
            </>}>
            {whatsapp_mode === 'link' ? <p className="mb-4 rounded-[14px] bg-info-soft p-3.5 text-[13px] text-ink-2" role="note">{t('crm.campaign.linkMode')}</p> : null}
            <div className="mb-4">
                <FilterBar id="campaigns" values={list.query.filters} onChange={list.setFilters} filters={filters} quickKey="status" searchKey="q" searchPlaceholder={t('crm.campaigns.search')} />
            </div>
            {campaigns.data.length === 0 && filtered ? (
                <Card><EmptyState icon={SearchX} title={t('list.emptyFiltered')} description={t('list.emptyFilteredHint')} action={<Button onClick={list.clearFilters}>{t('filters.clearAll')}</Button>} /></Card>
            ) : campaigns.data.length === 0 ? (
                <EmptyState icon={Megaphone} title={t('crm.campaigns.empty')} description={t('crm.campaigns.emptyHint')} action={<LinkButton href="/crm/campaigns/create" variant="primary" icon={<Plus className="size-4" />}>{t('crm.campaign.new')}</LinkButton>} />
            ) : (
                <div className="grid gap-3 md:grid-cols-2 xl:grid-cols-3">
                    {campaigns.data.map((c) => (
                        <Link key={c.id} href={`/crm/campaigns/${c.id}`} className="block rounded-2xl focus-visible:outline-none focus-visible:ring-2 focus-visible:ring-accent">
                            <Card interactive className="h-full">
                                <div className="flex items-start justify-between gap-2">
                                    <h2 className="min-w-0 truncate text-[16px] font-semibold" dir="auto">{c.name}</h2>
                                    <CampaignStatus status={c.status} />
                                </div>
                                <p className="mt-1 text-[12px] text-ink-3">
                                    {c.status === 'scheduled' && c.scheduled_at ? t('crm.campaign.scheduledFor', { date: formatDate(c.scheduled_at, true) }) : formatDate(c.started_at ?? c.created_at, true)}{c.by ? ` · ${c.by}` : ''}
                                </p>
                                <div className="mt-3 flex flex-wrap gap-1.5">{c.channels.map((ch) => <ChannelBadge key={ch} channel={ch} />)}</div>
                                <dl className="mt-4 grid grid-cols-4 gap-2 text-center">
                                    {(['queued', 'sent', 'failed', 'skipped'] as const).map((k) => (
                                        <div key={k} className="rounded-[10px] bg-surface-2 py-2">
                                            <dd className={`text-[18px] font-bold tabular-nums ${k === 'failed' && c.stats.failed ? 'text-danger' : k === 'sent' ? 'text-success' : ''}`}>{c.stats[k]}</dd>
                                            <dt className="text-[11px] text-ink-3">{t(`crm.report.${k}` as MessageKey)}</dt>
                                        </div>
                                    ))}
                                </dl>
                            </Card>
                        </Link>
                    ))}
                </div>
            )}
            {campaigns.meta.last_page > 1 ? <div className="mt-4"><Pagination meta={campaigns.meta} onPage={list.setPage} /></div> : null}
        </AppLayout>
    );
}
