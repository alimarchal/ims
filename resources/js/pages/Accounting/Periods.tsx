import { router } from '@inertiajs/react';
import { CalendarCheck, Lock, LockOpen } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, LinkButton, useConfirm } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { formatDate, isoDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

interface Period { key: string; name: string; start: string; end: string; status: string; entries: number; closed_at: string | null }

export default function Periods({ periods }: { periods: Period[] }) {
    const { t } = useT();
    const confirm = useConfirm();
    const month = isoDate(new Date()).slice(0, 7);
    const close = async (p: Period) => {
        const r = await confirm({ title: t('accounting.periods.closeTitle', { m: p.name }), description: t('accounting.periods.closeBody'), confirmLabel: t('accounting.periods.close') });
        if (r.confirmed) router.post(`/accounting/periods/${p.key}/close`, {}, { preserveScroll: true });
    };
    const reopen = async (p: Period) => {
        const r = await confirm({ title: t('accounting.periods.reopenTitle', { m: p.name }), confirmLabel: t('accounting.periods.reopen'), danger: true, reason: { label: t('accounting.reverse.reason'), required: true, minLength: 3 } });
        if (r.confirmed) router.post(`/accounting/periods/${p.key}/reopen`, { reason: r.reason }, { preserveScroll: true });
    };
    const statusKey = (s: string) => (`accounting.periods.status.${['open', 'closed', 'locked', 'draft'].includes(s) ? s : 'open'}`) as MessageKey;
    const isOpen = (p: Period) => p.status === 'open' || p.status === 'draft';
    const groups = [
        { key: 'open', title: t('accounting.periods.openMonths'), rows: periods.filter((p) => isOpen(p) && p.key <= month) },
        { key: 'closed', title: t('accounting.periods.closedMonths'), rows: periods.filter((p) => !isOpen(p)) },
        { key: 'future', title: t('accounting.periods.futureMonths'), rows: periods.filter((p) => isOpen(p) && p.key > month).reverse() },
    ].filter((g) => g.rows.length > 0);

    return (
        <AppLayout title={t('accounting.periods')} subtitle={t('accounting.periods.subtitle')} backHref="/accounting/chart">
            <div className="grid items-start gap-5 xl:grid-cols-[minmax(0,1fr)_22rem]">
                <div className="grid gap-6" data-testid="periods">
                    {groups.length === 0 ? <Card><EmptyState icon={CalendarCheck} title={t('accounting.periods.empty')} /></Card> : null}
                    {groups.map((g) => (
                        <section key={g.key} aria-label={g.title}>
                            <h2 className="mb-3 flex items-center gap-2 text-[15px] font-semibold text-ink">{g.title}<span className="text-[13px] font-normal text-ink-3 tabular-nums">{g.rows.length}</span></h2>
                            <ul className="grid gap-4 sm:grid-cols-2 2xl:grid-cols-3">
                                {g.rows.map((p) => (
                                    <li key={p.key}>
                                        <Card className="flex h-full flex-col gap-3">
                                            <div className="flex items-start justify-between gap-2">
                                                <div className="min-w-0">
                                                    <p className="text-[16px] font-semibold text-ink">{p.name}</p>
                                                    <p className="text-[12.5px] text-ink-3">{formatDate(p.start)} – {formatDate(p.end)}</p>
                                                </div>
                                                <Badge tone={p.status === 'open' ? 'success' : 'neutral'}>{t(p.key === month && p.status === 'open' ? 'accounting.periods.current' : statusKey(p.status))}</Badge>
                                            </div>
                                            <div className="mt-auto flex flex-wrap items-center justify-between gap-2 border-t border-line pt-3">
                                                <span className="text-[13px] text-ink-2 tabular-nums">{t('accounting.periods.entries', { n: p.entries })}
                                                    {p.closed_at ? <span className="block text-[12px] text-ink-3">{t('accounting.periods.closedOn', { d: formatDate(p.closed_at) })}</span> : null}
                                                </span>
                                                {p.status === 'open'
                                                    ? <Button size="sm" variant="secondary" icon={<Lock className="size-4" aria-hidden />} onClick={() => void close(p)} data-testid={`close-${p.key}`}>{t('accounting.periods.close')}</Button>
                                                    : p.status === 'closed' ? <Button size="sm" variant="ghost" icon={<LockOpen className="size-4" aria-hidden />} onClick={() => void reopen(p)} data-testid={`reopen-${p.key}`}>{t('accounting.periods.reopen')}</Button> : null}
                                            </div>
                                        </Card>
                                    </li>
                                ))}
                            </ul>
                        </section>
                    ))}
                </div>
                <Card className="xl:sticky xl:top-20">
                    <CardHeader title={t('accounting.periods.how')} />
                    <ol className="mt-3 list-decimal space-y-2 ps-5 text-[13.5px] text-ink-2">
                        <li>{t('accounting.periods.how1')}</li><li>{t('accounting.periods.how2')}</li><li>{t('accounting.periods.how3')}</li>
                    </ol>
                    <div className="mt-4 flex flex-wrap gap-2">
                        <LinkButton size="sm" href="/accounting/reports/trial-balance">{t('accounting.report.trial-balance')}</LinkButton>
                        <LinkButton size="sm" href="/accounting/reports/cash-book">{t('accounting.report.cash-book')}</LinkButton>
                    </div>
                </Card>
            </div>
        </AppLayout>
    );
}
