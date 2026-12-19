import { useMemo, useState } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Download, FileText, Image as ImageIcon, Pause, Pencil, Play, Plus, Printer, Send, Trash2 } from 'lucide-react';
import { Badge, Button, Card, buttonClass, DescriptionList, Input, LinkButton, SegmentedControl, Stat, Switch, useDialog } from '@/components/ui';
import { DateInput } from '@/components/form';
import { DataList, useInertiaList, type DataListColumn, type FilterDef } from '@/components/datalist';
import { FormModal } from '@/components/catalog/parts';
import { CardImage, StatusBadge, ValueLabel, type OfferCard } from '@/components/promotions/parts';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import type { PageMeta } from '@/types/core';

interface CouponRow { id: string; code: string; kind: 'shared' | 'personal' | 'batch'; recipient: string | null; recipient_type: string | null; max_uses: number | null; used: number; sent: number; skipped: number; delivered: number; channels: string[]; last_sent_at: string | null; expires_on: string | null; state: string }
interface Detail extends OfferCard {
    text: { value_en: string; applies_en: string; headline_en: string; headline_ur: string };
    headline_en: string | null; headline_ur: string | null; terms_en: string | null; terms_ur: string | null; branches: string[]; programs: string[]; courses: string[]; is_paused: boolean;
}
interface Props { offer: Detail; coupons: { data: CouponRow[]; meta: PageMeta }; png: boolean; designs: string[]; can: { manage: boolean; send: boolean } }

export default function OfferShow({ offer, coupons, png, designs, can }: Props) {
    const { t } = useT();
    const dialog = useDialog();
    const list = useInertiaList({ only: ['coupons'], defaults: {} });
    const [design, setDesign] = useState(offer.design);
    const [bw, setBw] = useState(false);
    const [lang, setLang] = useState<'both' | 'en' | 'ur'>('both');
    const [make, setMake] = useState<null | 'shared' | 'batch'>(null);
    const s = offer.stats;
    const qs = `design=${design}&bw=${bw ? 1 : 0}&lang=${lang}`;
    const base = `/promotions/offers/${offer.id}`;

    const form = useForm({ mode: 'shared', code: '', max_uses: '', expires_on: '', count: '10' });
    const openMake = (mode: 'shared' | 'batch') => { form.reset(); form.clearErrors(); form.setData('mode', mode); setMake(mode); };
    const saveMake = () => {
        form.transform((d) => ({ ...d, code: d.code || null, max_uses: d.max_uses || null, expires_on: d.expires_on || null, count: d.count || null }));
        form.post(`${base}/coupons`, { preserveScroll: true, onSuccess: () => setMake(null) });
    };
    const pause = () => router.post(`${base}/pause`, { paused: !offer.is_paused }, { preserveScroll: true });
    const remove = async () => {
        const r = await dialog.confirm({ title: t('promotions.delete.title', { name: offer.name }), description: t('promotions.delete.body'), danger: true, confirmLabel: t('common.delete') });
        if (r.confirmed) router.delete(base);
    };
    const cancelCoupon = async (c: CouponRow) => {
        const r = await dialog.confirm({ title: t('promotions.coupon.cancelTitle', { code: c.code }), description: t('promotions.coupon.cancelBody'), danger: true, confirmLabel: t('promotions.coupon.cancel') });
        if (r.confirmed) router.post(`/promotions/coupons/${c.id}/void`, { void: true }, { preserveScroll: true });
    };

    const actions = (
        <>
            {can.send ? <LinkButton href={`/promotions/send?offer=${offer.id}`} variant="primary" icon={<Send className="size-4" aria-hidden />}>{t('promotions.send')}</LinkButton> : null}
            {can.manage ? <>
                <LinkButton href={`${base}/edit`} icon={<Pencil className="size-4" aria-hidden />}>{t('common.edit')}</LinkButton>
                <Button icon={offer.is_paused ? <Play className="size-4" aria-hidden /> : <Pause className="size-4" aria-hidden />} onClick={pause}>{offer.is_paused ? t('promotions.resume') : t('promotions.pause')}</Button>
                <Button variant="ghost" icon={<Trash2 className="size-4" aria-hidden />} onClick={() => void remove()} aria-label={t('common.delete')} />
            </> : null}
        </>
    );

    const filters: FilterDef[] = [
        { key: 'cq', label: t('promotions.coupons.search'), type: 'text' },
        { key: 'coupon_status', label: t('promotions.coupons.state'), type: 'select', options: ['new', 'sent', 'redeemed', 'in_use', 'expired', 'void'].map((v) => ({ value: v, label: t(`promotions.status.${v}` as MessageKey) })) },
    ];
    const columns: DataListColumn<CouponRow>[] = useMemo(() => [
        { key: 'code', header: t('promotions.coupons.code'), card: 'title', required: true, cell: (c) => <span className="ltr-iso font-mono text-[13px] font-semibold tracking-wide">{c.code}</span>, value: (c) => c.code },
        { key: 'kind', header: t('promotions.coupons.kind'), card: 'subtitle', cell: (c) => (c.recipient ? <span>{c.recipient}</span> : <span className="text-ink-3">{t(`promotions.kind.${c.kind}` as MessageKey)}</span>), value: (c) => c.recipient ?? c.kind },
        { key: 'state', header: t('promotions.coupons.state'), card: 'badge', cell: (c) => <StatusBadge status={c.state} />, value: (c) => c.state },
        { key: 'sent', header: t('promotions.coupons.sent'), show: 'lg', cell: (c) => (c.sent ? <span className="tabular-nums">{c.sent}{c.channels.length ? <span className="text-ink-3"> · {c.channels.join(', ')}</span> : null}{c.skipped ? <Badge tone="warning" className="ms-2">{t('promotions.coupons.skipped', { n: c.skipped })}</Badge> : null}</span> : c.skipped ? <Badge tone="warning">{t('promotions.coupons.skipped', { n: c.skipped })}</Badge> : '—'), value: (c) => c.sent },
        { key: 'used', header: t('promotions.coupons.used'), align: 'end', show: 'lg', cell: (c) => <span className="tabular-nums">{c.used}{c.max_uses ? ` / ${c.max_uses}` : ''}</span>, value: (c) => c.used },
        { key: 'exp', header: t('promotions.coupons.expires'), show: 'lg', cell: (c) => (c.expires_on ? formatDate(c.expires_on) : '—'), value: (c) => c.expires_on },
    ], [t]);

    return (
        <AppLayout title={offer.name} subtitle={<span className="inline-flex flex-wrap items-center gap-2"><StatusBadge status={offer.status} /><ValueLabel type={offer.type} value={offer.value} /> · {offer.text.applies_en}</span>}
            backHref="/promotions" crumbs={[{ label: t('promotions.title'), href: '/promotions' }, { label: offer.name }]} actions={actions}>
            <div className="grid grid-cols-2 gap-3 lg:grid-cols-4">
                <Stat label={t('promotions.m.coupons')} value={s.coupons} />
                <Stat label={t('promotions.m.reached')} value={s.people} tone="info" hint={t('promotions.stat.messages', { sent: s.messages, skipped: s.skipped })} />
                <Stat label={t('promotions.m.redeemed')} value={s.redeemed} tone="success" hint={s.people > 0 ? `${Math.round((s.redeemed / s.people) * 100)}%` : undefined} />
                <Stat label={t('promotions.m.saved')} value={formatMoney(s.discount, { decimals: 0 })} tone="warning" hint={t('promotions.stat.billed', { amount: formatMoney(s.billed, { decimals: 0 }) })} />
            </div>

            <div className="grid gap-4 lg:grid-cols-[minmax(0,1fr)_340px]">
                <div className="flex min-w-0 flex-col gap-4">
                    <Card>
                        <DescriptionList columns={2} items={[
                            { label: t('promotions.form.discount'), value: <span><ValueLabel type={offer.type} value={offer.value} /> · {offer.text.applies_en}</span> },
                            { label: t('promotions.form.valid'), value: `${offer.valid_from ? formatDate(offer.valid_from) : '…'} → ${offer.valid_to ? formatDate(offer.valid_to) : '…'}` },
                            { label: t('promotions.form.branches'), value: offer.branches.length ? offer.branches.join(', ') : t('promotions.form.everywhere') },
                            { label: t('promotions.form.programs'), value: offer.programs.length ? offer.programs.join(', ') : t('promotions.form.anyProgram') },
                            { label: t('promotions.form.courses'), value: offer.courses.length ? offer.courses.join(', ') : t('promotions.form.anyCourse') },
                            { label: t('promotions.form.limits'), value: [offer.max_redemptions ? t('promotions.rule.cap', { n: offer.max_redemptions }) : t('promotions.rule.noCap'), offer.one_per_student ? t('promotions.rule.onePer') : null, offer.stackable ? t('promotions.rule.stackable') : t('promotions.rule.single'), offer.requires_approval ? t('promotions.rule.approval') : null].filter(Boolean).join(' · ') },
                        ]} />
                    </Card>

                    <DataList
                        id="promotions-coupons" title={t('promotions.coupons.title')} list={list} rows={coupons.data} meta={coupons.meta} rowKey={(c) => c.id}
                        searchKey="cq" searchPlaceholder={t('promotions.coupons.search')} filters={filters} columns={columns}
                        rowActions={(c) => [
                            { key: 'pdf', label: t('promotions.card.pdf'), onClick: () => window.open(`/promotions/coupons/${c.id}/card.pdf?${qs}`, '_blank') },
                            ...(png ? [{ key: 'png', label: t('promotions.card.png'), onClick: () => window.open(`/promotions/coupons/${c.id}/card.png?${qs}&download=1`, '_blank') }] : []),
                            ...(can.send ? [{ key: 'send', label: t('promotions.send'), onClick: () => router.visit(`/promotions/send?offer=${offer.id}`) }] : []),
                            ...(can.manage && c.state !== 'void' ? [{ key: 'void', label: t('promotions.coupon.cancel'), danger: true, onClick: () => void cancelCoupon(c) }] : []),
                        ]}
                        emptyTitle={t('promotions.coupons.empty')} emptyDescription={t('promotions.coupons.emptyHint')}
                        toolbar={can.manage ? <>
                            <Button size="sm" variant="tinted" icon={<Plus className="size-3.5" aria-hidden />} onClick={() => openMake('shared')} data-testid="make-shared">{t('promotions.make.shared')}</Button>
                            <Button size="sm" variant="tinted" icon={<Plus className="size-3.5" aria-hidden />} onClick={() => openMake('batch')} data-testid="make-batch">{t('promotions.make.batch')}</Button>
                        </> : undefined}
                    />
                </div>

                <Card className="flex h-fit flex-col gap-3 lg:sticky lg:top-24">
                    <h3 className="text-[15px] font-semibold">{t('promotions.card.title')}</h3>
                    <CardImage src={`${base}/card-preview.png?${qs}`} alt={t('promotions.card.title')} />
                    <SegmentedControl label={t('promotions.form.design')} value={design} onChange={setDesign} size="sm" options={designs.map((x) => ({ value: x, label: t(`promotions.design.${x}` as MessageKey) }))} />
                    <div className="flex flex-wrap items-center justify-between gap-2">
                        <SegmentedControl label={t('promotions.card.lang')} value={lang} onChange={setLang} size="sm" options={[{ value: 'both', label: 'EN + اردو' }, { value: 'en', label: 'EN' }, { value: 'ur', label: 'اردو' }]} />
                        <Switch label={t('promotions.card.bw')} checked={bw} onChange={setBw} />
                    </div>
                    <div className="flex flex-col gap-2">
                        <a href={`${base}/cards.pdf?${qs}`} target="_blank" rel="noreferrer" className={buttonClass('primary', 'md', true)} data-testid="print-sheet"><Printer className="size-4" aria-hidden />{t('promotions.card.print')}</a>
                        <a href={`${base}/card-preview.pdf?${qs}`} target="_blank" rel="noreferrer" className="inline-flex items-center justify-center gap-2 text-[13px] text-accent hover:underline"><FileText className="size-4" aria-hidden />{t('promotions.card.samplePdf')}</a>
                        {png ? <a href={`${base}/card-preview.png?${qs}`} target="_blank" rel="noreferrer" className="inline-flex items-center justify-center gap-2 text-[13px] text-accent hover:underline"><ImageIcon className="size-4" aria-hidden /><Download className="size-3.5" aria-hidden />{t('promotions.card.samplePng')}</a> : <p className="text-center text-[12px] text-ink-3">{t('promotions.card.noPng')}</p>}
                    </div>
                    <p className="text-[12.5px] text-ink-3">{t('promotions.card.help')}</p>
                </Card>
            </div>

            <FormModal open={make !== null} onClose={() => setMake(null)} busy={form.processing} onSubmit={saveMake}
                title={make === 'shared' ? t('promotions.make.shared') : t('promotions.make.batch')} description={make === 'shared' ? t('promotions.make.sharedHint') : t('promotions.make.batchHint')}>
                {make === 'shared' ? (
                    <>
                        <Input label={t('promotions.make.code')} labelAside={t('catalog.optional')} dir="ltr" value={form.data.code} maxLength={24} error={form.errors.code} hint={t('promotions.make.codeHint')}
                            onChange={(e) => form.setData('code', e.target.value.toUpperCase().replace(/[^A-Z0-9-]/g, ''))} data-testid="coupon-code" />
                        <div className="grid gap-3 sm:grid-cols-2">
                            <Input label={t('promotions.make.maxUses')} labelAside={t('catalog.optional')} type="number" min={1} value={form.data.max_uses} error={form.errors.max_uses} onChange={(e) => form.setData('max_uses', e.target.value)} />
                            <DateInput label={t('promotions.make.expires')} labelAside={t('catalog.optional')} value={form.data.expires_on} error={form.errors.expires_on} onChange={(v) => form.setData('expires_on', v)} />
                        </div>
                    </>
                ) : <Input label={t('promotions.make.count')} type="number" min={1} max={200} value={form.data.count} error={form.errors.count} onChange={(e) => form.setData('count', e.target.value)} data-testid="batch-count" />}
            </FormModal>
        </AppLayout>
    );
}
