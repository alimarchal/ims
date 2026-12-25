import { useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Undo2 } from 'lucide-react';
import { Badge, Button, Card, CardHeader, DescriptionList, Pagination, Stat, Textarea } from '@/components/ui';
import { FormModal, Money } from '@/components/catalog/parts';
import { useInertiaList } from '@/components/datalist';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface Props {
    revision: { id: string; title: string; effective_from: string; apply_to: string; status: string; applied_at: string | null; applied_by: string | null; reversed_by: string | null; reason: string | null; reversal_reason: string | null; honour_price_lock: boolean; reversed_at: string | null; created_by: string | null };
    rates: { fee_type: string; target: string | null; pace: string | null; branch: string | null; old: string; new: string }[];
    items: { data: { student: string; admission_no: string; invoice: string | null; due_date: string; description: string; old_amount: string; new_amount: string }[]; meta: PageMeta };
    totals: { lines: number; old_total: string; new_total: string; difference: string };
    undo_blocker: string | null;
    can: { revise: boolean };
}
const signed = (v: string) => (Number(v) > 0 ? '+' : '') + Number(v).toLocaleString('en-US', { maximumFractionDigits: 2 });

export default function RevisionShow({ revision: r, rates, items, totals, undo_blocker, can }: Props) {
    const { t } = useT();
    const [undoing, setUndoing] = useState(false);
    const form = useForm({ reason: '' });
    const list = useInertiaList({ only: ['items'] });
    const applied = r.status === 'applied';

    return (
        <AppLayout
            title={r.title} backHref="/fees/revisions"
            subtitle={<span className="inline-flex flex-wrap items-center gap-2"><Badge tone={applied ? 'success' : 'neutral'}>{t(`catalog.rev.status.${r.status}` as MessageKey)}</Badge>{t('catalog.rev.effectiveOn', { date: formatDate(r.effective_from) })}</span>}
            actions={<>
                <PagePrint title={r.title} period={t('catalog.rev.effectiveOn', { date: formatDate(r.effective_from) })} sections={async () => [
                    section(rates, [{ header: t('catalog.rate.feeType'), text: (x) => [x.fee_type, x.target, x.pace, x.branch].filter(Boolean).join(' · ') }, { header: t('catalog.rev.pOld'), end: true, text: (x) => formatMoney(x.old) }, { header: t('catalog.rev.pNew'), end: true, text: (x) => formatMoney(x.new) }], t('catalog.rev.pRatesTitle')),
                    section((await list.fetchAll?.(items.data, items.meta, 3000)) ?? items.data, [
                        { header: t('cert.att.student'), text: (x) => `${x.student}\n${x.admission_no}` }, { header: t('billing.invoice'), text: (x) => `${x.invoice ?? ''}\n${x.description}` }, { header: t('billing.col.due'), text: (x) => formatDate(x.due_date) },
                        { header: t('catalog.rev.pOld'), text: (x) => formatMoney(x.old_amount), total: (x) => x.old_amount }, { header: t('catalog.rev.pNew'), text: (x) => formatMoney(x.new_amount), total: (x) => x.new_amount },
                    ], t('catalog.rev.pRowsTitle', { n: totals.lines })),
                ]} />
                {applied && can.revise ? <Button variant="danger-ghost" icon={<Undo2 className="size-4" aria-hidden />} onClick={() => { form.reset(); setUndoing(true); }} data-testid="undo-revision">{t('catalog.rev.undo')}</Button> : null}
            </>}
        >
            {applied && undo_blocker ? <p className="mb-4 rounded-xl bg-warning-soft px-4 py-3 text-[14px] text-warning" role="status" data-testid="undo-blocker">{undo_blocker}</p> : null}
            {r.status === 'reversed' ? <p className="mb-4 rounded-xl bg-active px-4 py-3 text-[14px] text-ink-2" role="status">{t('catalog.rev.reversedNote', { by: r.reversed_by ?? '—', reason: r.reversal_reason ?? '' })}</p> : null}

            <div className="mb-4 grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label={t('catalog.rev.pRates')} value={rates.length} tone="accent" />
                <Stat label={t('catalog.rev.pLines')} value={totals.lines} tone="info" />
                <Stat label={t('catalog.rev.pOld')} value={<Money value={totals.old_total} />} tone="neutral" />
                <Stat label={t('catalog.rev.pDiff')} value={signed(totals.difference)} hint={<span>{t('catalog.rev.pNew')}: <Money value={totals.new_total} /></span>} tone="success" />
            </div>

            <Card className="mb-4">
                <DescriptionList columns={3} items={[
                    { label: t('catalog.rev.whoShort'), value: t(`catalog.rev.apply.${r.apply_to}` as MessageKey) },
                    { label: t('catalog.rev.honourLock'), value: r.honour_price_lock ? t('common.yes') : t('common.no') },
                    { label: t('catalog.rev.appliedBy'), value: r.applied_by ? `${r.applied_by} · ${formatDate(r.applied_at, true)}` : '—' },
                    { label: t('catalog.rev.reason'), value: r.reason },
                ]} />
            </Card>

            <Card flush className="mb-4">
                <div className="p-5 pb-0 sm:p-6 sm:pb-0"><CardHeader title={t('catalog.rev.pRatesTitle')} /></div>
                <ul className="divide-y divide-line">
                    {rates.map((x, i) => (
                        <li key={i} className="flex flex-wrap items-center gap-x-3 gap-y-1 px-5 py-2.5 sm:px-6">
                            <span className="min-w-0 flex-1 basis-48 text-[14px] text-ink">{x.fee_type}{x.target ? ` · ${x.target}` : ''}{x.pace ? ` · ${x.pace}` : ''}{x.branch ? ` · ${x.branch}` : ''}</span>
                            <Money value={x.old} className="text-ink-3 line-through" /><Money value={x.new} className="font-semibold text-ink" />
                        </li>
                    ))}
                </ul>
            </Card>

            <Card flush>
                <div className="p-5 pb-0 sm:p-6 sm:pb-0"><CardHeader title={t('catalog.rev.pRowsTitle', { n: totals.lines })} /></div>
                {items.data.length === 0 ? <p className="px-6 py-6 text-center text-[14px] text-ink-3">{t('catalog.rev.noRows')}</p> : (
                    <>
                        <ul className="divide-y divide-line">
                            {items.data.map((x, i) => (
                                <li key={i} className="flex flex-wrap items-center gap-x-4 gap-y-1 px-5 py-3 sm:px-6">
                                    <span className="min-w-0 flex-1 basis-52"><span className="block font-medium text-ink">{x.student} <span className="ltr-iso text-[12px] font-normal text-ink-3">{x.admission_no}</span></span><span className="text-[12px] text-ink-3"><span className="ltr-iso">{x.invoice ?? '—'}</span> · {formatDate(x.due_date)} · {x.description}</span></span>
                                    <span className="flex items-center gap-2 text-[14px]"><Money value={x.old_amount} className="text-ink-3 line-through" /><span aria-hidden>→</span><Money value={x.new_amount} className="font-semibold" /></span>
                                </li>
                            ))}
                        </ul>
                        {items.meta.last_page > 1 ? <Pagination meta={items.meta} onPage={(p) => router.get(window.location.pathname, { page: p }, { preserveScroll: true, preserveState: true, only: ['items'] })} /> : null}
                    </>
                )}
            </Card>

            <FormModal open={undoing} onClose={() => setUndoing(false)} title={t('catalog.rev.undoTitle')} description={t('catalog.rev.undoBody')} danger submitLabel={t('catalog.rev.undo')} busy={form.processing}
                onSubmit={() => form.post(`/fees/revisions/${r.id}/undo`, { onSuccess: () => setUndoing(false) })}>
                <Textarea label={t('catalog.rev.reason')} required data-autofocus rows={3} value={form.data.reason} error={form.errors.reason} onChange={(e) => form.setData('reason', e.target.value)} />
            </FormModal>
        </AppLayout>
    );
}
