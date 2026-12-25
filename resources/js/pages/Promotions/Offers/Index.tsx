import { useMemo, useState } from 'react';
import { Link } from '@inertiajs/react';
import { BarChart3, Megaphone, Plus, Send, Ticket } from 'lucide-react';
import { Button, Card, EmptyState, LinkButton, Stat } from '@/components/ui';
import { FilterBar, type FilterDef } from '@/components/datalist';
import { StatusBadge, ValueLabel, type OfferCard } from '@/components/promotions/parts';
import { PagePrint, section } from '@/components/print';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';
import { Can } from '@/lib/permissions';

interface Props {
    offers: OfferCard[];
    totals: { active: number; sent: number; redeemed: number };
    can: { manage: boolean; send: boolean };
}

export default function OffersIndex({ offers, totals, can }: Props) {
    const { t } = useT();
    const [values, setValues] = useState<Record<string, string>>({});
    const rows = useMemo(
        () => offers.filter((o) => (!values.status || o.status === values.status) && o.name.toLowerCase().includes((values.q ?? '').toLowerCase())),
        [offers, values],
    );
    const filters: FilterDef[] = [
        { key: 'status', label: t('promotions.filter.status'), type: 'select', options: ['active', 'upcoming', 'ended', 'paused'].map((v) => ({ value: v, label: t(`promotions.status.${v}` as MessageKey) })) },
    ];

    const actions = (
        <>
            <PagePrint title={t('promotions.title')} filters={[...filters, { key: 'q', label: t('catalog.search'), type: 'text' }]} values={values} disabled={rows.length === 0} sections={() => [section(rows, [
                { header: t('promotions.title'), text: (o) => o.name }, { header: t('promotions.filter.status'), text: (o) => t(`promotions.status.${o.status}` as MessageKey) },
                { header: t('catalog.disc.value'), text: (o) => (o.type === 'percent' ? `${Number(o.value)}%` : formatMoney(o.value)) },
                { header: t('life.report.period'), text: (o) => `${o.valid_from ? formatDate(o.valid_from) : '…'} – ${o.valid_to ? formatDate(o.valid_to) : '…'}` },
                { header: t('promotions.m.coupons'), end: true, text: (o) => o.stats.coupons }, { header: t('promotions.m.reached'), end: true, text: (o) => o.stats.people }, { header: t('promotions.m.redeemed'), end: true, text: (o) => o.stats.redeemed },
                { header: t('promotions.m.saved'), text: (o) => formatMoney(o.stats.discount), total: (o) => o.stats.discount },
            ])]} />
            <Can perm="reports.view">
                <LinkButton href="/reports/promotions" icon={<BarChart3 className="size-4" aria-hidden />}>{t('promotions.report')}</LinkButton>
            </Can>
            {can.send ? <LinkButton href="/promotions/send" icon={<Send className="size-4" aria-hidden />}>{t('promotions.send')}</LinkButton> : null}
            {can.manage ? <LinkButton href="/promotions/offers/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('promotions.new')}</LinkButton> : null}
        </>
    );

    return (
        <AppLayout title={t('promotions.title')} subtitle={t('promotions.subtitle')} actions={actions}>
            <div className="grid gap-3 sm:grid-cols-3">
                <Stat label={t('promotions.stat.active')} value={totals.active} icon={<Megaphone className="size-5" aria-hidden />} />
                <Stat label={t('promotions.stat.reached')} value={totals.sent} icon={<Send className="size-5" aria-hidden />} tone="info" />
                <Stat label={t('promotions.stat.redeemed')} value={totals.redeemed} icon={<Ticket className="size-5" aria-hidden />} tone="success" />
            </div>

            <div className="my-5"><FilterBar id="offers" values={values} onChange={setValues} filters={filters} quickKey="status" searchKey="q" searchPlaceholder={t('promotions.search')} /></div>

            {rows.length === 0 ? (
                <EmptyState title={offers.length === 0 ? t('promotions.empty') : t('promotions.noMatch')} description={offers.length === 0 ? t('promotions.emptyHint') : undefined}
                    action={offers.length > 0 ? <Button onClick={() => setValues({})}>{t('filters.clearAll')}</Button> : can.manage ? <LinkButton href="/promotions/offers/create" variant="primary" icon={<Plus className="size-4" aria-hidden />}>{t('promotions.new')}</LinkButton> : undefined} />
            ) : (
                <div className="grid gap-4 md:grid-cols-2 xl:grid-cols-3" data-testid="offer-list">
                    {rows.map((o) => (
                        <Link key={o.id} href={`/promotions/offers/${o.id}`} className="group block rounded-2xl focus-visible:outline-2" data-testid="offer-card">
                            <Card className="flex h-full flex-col gap-3 transition duration-200 group-hover:-translate-y-0.5 group-hover:shadow-[var(--shadow-md)]">
                                <div className="flex items-start justify-between gap-2">
                                    <div className="min-w-0">
                                        <h3 className="truncate text-[16px] font-semibold text-ink">{o.name}</h3>
                                        <p className="text-[12.5px] text-ink-3">
                                            {o.valid_from ? formatDate(o.valid_from) : '…'} → {o.valid_to ? formatDate(o.valid_to) : '…'}
                                        </p>
                                    </div>
                                    <StatusBadge status={o.status} />
                                </div>
                                <div className="flex items-baseline gap-2">
                                    <span className="rounded-lg px-2.5 py-1 text-[20px] font-bold text-white" style={{ background: o.accent }}><ValueLabel type={o.type} value={o.value} /></span>
                                    <span className="text-[13px] text-ink-2">
                                        {o.kinds.length ? o.kinds.map((k) => t(`catalog.feeKind.${k}` as MessageKey)).join(' · ') : t('promotions.allFees')}
                                    </span>
                                </div>
                                <dl className="mt-auto grid grid-cols-4 gap-2 border-t border-line pt-3 text-center">
                                    <Metric label={t('promotions.m.coupons')} value={o.stats.coupons} />
                                    <Metric label={t('promotions.m.reached')} value={o.stats.people} />
                                    <Metric label={t('promotions.m.redeemed')} value={o.stats.redeemed} />
                                    <Metric label={t('promotions.m.saved')} value={formatMoney(o.stats.discount, { decimals: 0, symbol: false })} />
                                </dl>
                            </Card>
                        </Link>
                    ))}
                </div>
            )}
        </AppLayout>
    );
}

function Metric({ label, value }: { label: string; value: string | number }) {
    return (
        <div className="min-w-0">
            <dd className="text-[16px] font-semibold text-ink tabular-nums">{value}</dd>
            <dt className="truncate text-[11px] text-ink-3">{label}</dt>
        </div>
    );
}
