import { Link, router } from '@inertiajs/react';
import { Pencil, Plus, Share2, Trash2 } from 'lucide-react';
import { Badge, Card, EmptyState, IconButton, buttonClass, useDialog } from '@/components/ui';
import { FilterBar, type FilterDef } from '@/components/datalist';
import AppLayout from '@/layouts/AppLayout';
import { formatDate } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Saved { id: string; name: string; source: string; source_label: { en: string; ur: string }; shared: boolean; author: string | null; mine: boolean; editable: boolean; updated_at: string | null }

interface Props { reports: Saved[]; applied: Record<string, string>; sources: { value: string; label: { en: string; ur: string } }[]; can_manage: boolean }

export default function BuilderIndex({ reports, applied, sources, can_manage }: Props) {
    const { t, pick } = useT();
    const dialog = useDialog();
    const filtered = Object.keys(applied).length > 0;
    const filters: FilterDef[] = [
        { key: 'q', label: t('list.search'), type: 'text' },
        { key: 'owner', label: t('reporting.builder.owner'), type: 'select', options: [{ value: 'mine', label: t('reporting.builder.mine') }, { value: 'shared', label: t('reporting.builder.shared') }] },
        { key: 'source', label: t('reporting.builder.source'), type: 'multiselect', options: sources.map((s) => ({ value: s.value, label: pick(s.label) })) },
    ];
    const remove = async (r: Saved) => {
        const c = await dialog.confirm({ title: t('reporting.builder.deleteTitle', { name: r.name }), description: t('reporting.builder.deleteBody'), danger: true, confirmLabel: t('common.delete') });
        if (c.confirmed) router.delete(`/reporting/builder/${r.id}`);
    };
    const newBtn = can_manage ? <Link href="/reporting/builder/new" className={buttonClass('primary')} data-testid="builder-new"><Plus className="size-4" aria-hidden />{t('reporting.builder.new')}</Link> : null;

    return (
        <AppLayout title={t('reporting.builder.title')} subtitle={t('reporting.builder.sub')} actions={newBtn}>
            {reports.length > 0 || filtered ? (
                <Card flush className="no-print mb-5 px-4 py-4 sm:px-6">
                    <FilterBar id="report-builder" values={applied} filters={filters} searchKey="q" searchPlaceholder={t('reporting.builder.search')} quickKey="owner"
                        onChange={(filter) => router.get('/reporting/builder', { filter }, { preserveState: true, preserveScroll: true, replace: true })} />
                </Card>
            ) : null}
            {reports.length === 0 && filtered ? (
                <Card><EmptyState title={t('list.emptyFiltered')} description={t('list.emptyFilteredHint')} /></Card>
            ) : reports.length === 0 ? (
                <Card><EmptyState title={t('reporting.builder.empty')} description={t('reporting.builder.emptyHint')} action={newBtn} /></Card>
            ) : (
                <Card flush>
                    <ul className="divide-y divide-line">
                        {reports.map((r) => (
                            <li key={r.id} className="flex flex-wrap items-center gap-3 px-4 py-3">
                                <div className="min-w-0 flex-1">
                                    <Link href={`/reporting/builder/run/${r.id}`} className="font-medium hover:underline">{r.name}</Link>
                                    <p className="mt-0.5 flex flex-wrap items-center gap-1.5 text-[12px] text-ink-3">
                                        <Badge>{pick(r.source_label)}</Badge>
                                        {r.shared ? <Badge tone="accent" icon={<Share2 className="size-3" aria-hidden />}>{t('reporting.builder.shared')}</Badge> : null}
                                        {r.mine ? null : <span>{r.author}</span>}
                                        {r.updated_at ? <span>{formatDate(r.updated_at.slice(0, 10))}</span> : null}
                                    </p>
                                </div>
                                {r.editable ? (
                                    <>
                                        <Link href={`/reporting/builder/${r.id}/edit`} className={buttonClass('ghost')} aria-label={t('reporting.rem.edit')}><Pencil className="size-4" aria-hidden /></Link>
                                        <IconButton label={t('common.delete')} variant="danger-ghost" onClick={() => void remove(r)} icon={<Trash2 className="size-4" />} />
                                    </>
                                ) : null}
                            </li>
                        ))}
                    </ul>
                </Card>
            )}
        </AppLayout>
    );
}
