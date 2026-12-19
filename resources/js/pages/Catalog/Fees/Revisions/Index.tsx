import { Plus } from 'lucide-react';
import { Badge, LinkButton, type Tone } from '@/components/ui';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { Money } from '@/components/catalog/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Rev { id: string; title: string; effective_from: string; apply_to: string; status: string; rates_count: number; items_count: number; applied_at: string | null; applied_by: string | null; difference: string }
const tone: Record<string, Tone> = { applied: 'success', reversed: 'neutral', draft: 'warning', previewed: 'info' };

export default function RevisionsIndex({ revisions, can }: { revisions: { data: Rev[]; meta: PageMeta }; can: { revise: boolean } }) {
    const { t } = useT();
    const list = useInertiaList({ only: ['revisions'], defaults: { sort: '-created_at' } });
    const filters: FilterDef[] = [
        { key: 'q', label: t('catalog.search'), type: 'text' },
        { key: 'status', label: t('catalog.status'), type: 'multiselect', options: ['applied', 'reversed'].map((s) => ({ value: s, label: t(`catalog.rev.status.${s}` as MessageKey) })) },
    ];
    const columns: DataListColumn<Rev>[] = [
        { key: 'title', header: t('catalog.rev.title'), sortKey: 'title', card: 'title', required: true, cell: (r) => <span className="font-medium text-ink">{r.title}</span>, value: (r) => r.title },
        { key: 'eff', header: t('catalog.rev.effective'), sortKey: 'effective_from', card: 'subtitle', cell: (r) => formatDate(r.effective_from), value: (r) => r.effective_from },
        { key: 'status', header: t('catalog.status'), card: 'badge', cell: (r) => <Badge tone={tone[r.status] ?? 'neutral'}>{t(`catalog.rev.status.${r.status}` as MessageKey)}</Badge>, value: (r) => r.status },
        { key: 'apply', header: t('catalog.rev.whoShort'), show: 'lg', cell: (r) => t(`catalog.rev.apply.${r.apply_to}` as MessageKey), value: (r) => r.apply_to },
        { key: 'rates', header: t('catalog.rev.pRates'), align: 'end', cell: (r) => <span className="tabular-nums">{r.rates_count}</span>, value: (r) => r.rates_count },
        { key: 'items', header: t('catalog.rev.pLines'), align: 'end', cell: (r) => <span className="tabular-nums">{r.items_count}</span>, value: (r) => r.items_count },
        { key: 'diff', header: t('catalog.rev.pDiff'), align: 'end', cell: (r) => <Money value={r.difference} />, value: (r) => r.difference },
        { key: 'by', header: t('catalog.rev.appliedBy'), show: 'xl', cell: (r) => r.applied_by ?? '—', value: (r) => r.applied_by },
    ];
    const newBtn = can.revise ? <LinkButton href="/fees/revisions/new" variant="primary" icon={<Plus className="size-4" aria-hidden />} data-testid="new-revision">{t('catalog.rev.start')}</LinkButton> : null;

    return (
        <AppLayout title={t('catalog.revisions')} subtitle={t('catalog.revisions.hint')} actions={newBtn}>
            <DataList
                id="catalog-revisions" title={t('catalog.revisions')} list={list} rows={revisions.data} meta={revisions.meta} rowKey={(r) => r.id} rowHref={(r) => `/fees/revisions/${r.id}`}
                searchKey="q" searchPlaceholder={t('catalog.rev.searchHint')} filters={filters} columns={columns}
                emptyTitle={t('catalog.rev.empty')} emptyDescription={t('catalog.rev.emptyHint')} emptyAction={newBtn}
            />
        </AppLayout>
    );
}
