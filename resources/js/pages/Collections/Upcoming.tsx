import { useState } from 'react';
import { Link, router } from '@inertiajs/react';
import { CalendarClock } from 'lucide-react';
import { Badge, Button, Card, CardHeader, EmptyState, SegmentedControl, buttonClass } from '@/components/ui';
import { Money } from '@/components/billing/parts';
import { HeatStrip, PromiseModal, RemindModal, SheetMenu, StudentCard } from '@/components/collections/parts';
import type { DayCell, DayGroup, DeskCan, DeskRow, Group, GroupKind, Paged } from '@/components/collections/types';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { formatDate, formatNumber } from '@/lib/format';
import { useT } from '@/lib/i18n';

interface Props {
    today: string; days: 7 | 14 | 30; date: string; all_branches: boolean; filters: { group: GroupKind; key: string | null };
    strip: DayCell[]; summary: { amount: string; invoices: number; scheduled: string }; by_day: Record<string, DayGroup[]>;
    groups: Group[]; rows: Paged<DeskRow>; can: Pick<DeskCan, 'collect' | 'remind'>;
}

export default function Upcoming({ today, days, date, all_branches, filters, strip, summary, by_day, groups, rows, can }: Props) {
    const { t } = useT();
    const [remind, setRemind] = useState<DeskRow[] | null>(null);
    const [promise, setPromise] = useState<DeskRow | null>(null);
    const go = (patch: Record<string, string | number | null>) => {
        const q: Record<string, string | number> = { days, group: filters.group, date };
        if (filters.key) q.key = filters.key;
        Object.entries(patch).forEach(([k, v]) => { if (v === null) delete q[k]; else q[k] = v; });
        router.get('/collections/upcoming', q, { preserveState: true, preserveScroll: true, replace: true });
    };
    const groupOptions: Array<{ value: GroupKind; label: string }> = [
        { value: 'teacher', label: t('collections.group.teacher') }, { value: 'room', label: t('collections.group.room') },
        { value: 'slot', label: t('collections.group.slot') }, { value: 'program', label: t('collections.group.program') },
        ...(all_branches ? [{ value: 'branch' as GroupKind, label: t('collections.group.branch') }] : []),
    ];
    const busy = strip.filter((d) => d.invoices > 0);
    const tomorrow = strip[0]?.date;
    const dayLabel = (d: string) => (d === tomorrow ? `${t('collections.up.tomorrow')} · ${formatDate(d)}` : new Date(`${d}T00:00:00`).toLocaleDateString(undefined, { weekday: 'long', day: 'numeric', month: 'short' }));
    const can3: DeskCan = { collect: can.collect, remind: can.remind, promise: false };

    return (
        <AppLayout title={t('collections.up.title')} subtitle={t('collections.up.subtitle')} backHref="/collections"
            actions={<>
                <Link href="/collections" className={buttonClass('secondary', 'md')}>{t('collections.back')}</Link>
                <SheetMenu date={date} group={filters.group} keyValue={filters.key} label={t('collections.up.printDay')} />
            </>}>
            <div className="mb-4 flex flex-wrap items-center gap-3">
                <SegmentedControl label={t('collections.up.title')} value={String(days) as '7' | '14' | '30'} options={[7, 14, 30].map((n) => ({ value: String(n) as '7' | '14' | '30', label: t('collections.up.days', { n }) }))} onChange={(v) => go({ days: Number(v), date: null, key: null })} />
                <div className="overflow-x-auto max-w-full"><SegmentedControl label={t('collections.group.by')} value={filters.group} options={groupOptions} onChange={(g) => go({ group: g, key: null })} /></div>
            </div>

            <div className="mb-5 grid grid-cols-2 gap-3 lg:grid-cols-3">
                <Card className="!p-4"><p className="text-[12px] text-ink-3">{t('collections.up.total')}</p><p className="text-[24px] font-semibold text-ink"><Money value={summary.amount} strong /></p></Card>
                <Card className="!p-4"><p className="text-[12px] text-ink-3">{t('collections.up.fees')}</p><p className="text-[24px] font-semibold text-ink tabular-nums">{summary.invoices}</p></Card>
                <Card className="col-span-2 !p-4 lg:col-span-1"><p className="text-[12px] text-ink-3">{t('collections.up.notIssued')}</p><p className="text-[24px] font-semibold text-ink"><Money value={summary.scheduled} strong /></p></Card>
            </div>

            <Card className="mb-5 !p-4">
                <p className="mb-2 text-[13px] text-ink-3">{t('collections.up.heat')}</p>
                <HeatStrip days={strip} selected={date} onPick={(d) => go({ date: d })} />
            </Card>

            <div className="grid gap-5 xl:grid-cols-[minmax(0,1fr)_26rem]">
                <div className="min-w-0 space-y-3">
                    <h2 className="text-[17px] font-semibold text-ink">{t('collections.up.agenda')}</h2>
                    {busy.length === 0 ? <Card><EmptyState icon={CalendarClock} title={t('collections.up.noneAll')} compact /></Card> : busy.map((d) => (
                        <button key={d.date} type="button" onClick={() => go({ date: d.date })} aria-pressed={d.date === date}
                            className={cn('block w-full rounded-2xl bg-surface p-4 text-start shadow-[var(--shadow-sm)] transition hover:-translate-y-0.5', d.date === date && 'ring-2 ring-accent')}>
                            <div className="flex items-center justify-between gap-3">
                                <p className="text-[16px] font-semibold text-ink">{dayLabel(d.date)}</p>
                                <p className="text-[18px] font-semibold text-ink"><Money value={d.amount} strong /></p>
                            </div>
                            <p className="text-[12.5px] text-ink-3">{t('collections.students', { n: d.students })} · {t('collections.invoices', { n: d.invoices })}{Number(d.scheduled) > 0 ? ` · ${t('collections.up.notIssued')}: ${formatNumber(Number(d.scheduled))}` : ''}</p>
                            {(by_day[d.date] ?? []).length > 0 ? (
                                <p className="mt-2 flex flex-wrap gap-1.5">
                                    {(by_day[d.date] ?? []).slice(0, 6).map((g) => (
                                        <Badge key={g.key} tone="neutral">{g.label || t('collections.group.none')}: {formatNumber(Number(g.amount))}</Badge>
                                    ))}
                                </p>
                            ) : null}
                        </button>
                    ))}

                    <Card>
                        <CardHeader title={t('collections.up.breakdown')} description={t(`collections.group.${filters.group}` as 'collections.group.teacher')} />
                        <ul className="divide-y divide-line/60">
                            {groups.map((g) => (
                                <li key={g.key}>
                                    <button type="button" onClick={() => go({ key: filters.key === g.key ? null : g.key })} className={cn('flex min-h-12 w-full items-center gap-3 px-1 py-2 text-start', filters.key === g.key && 'font-semibold text-accent')}>
                                        <span className="min-w-0 flex-1 truncate text-[15px]">{g.label || t('collections.group.none')}{all_branches && g.branch && (filters.group === 'room' || filters.group === 'slot') ? <span className="text-ink-3"> · {g.branch}</span> : null}</span>
                                        <span className="text-[12px] text-ink-3">{t('collections.students', { n: g.students })}</span>
                                        <Money value={g.amount} strong />
                                    </button>
                                </li>
                            ))}
                            {groups.length === 0 ? <li className="py-3 text-[14px] text-ink-3">{t('collections.up.noneAll')}</li> : null}
                        </ul>
                    </Card>
                </div>

                <aside className="min-w-0 space-y-3">
                    <h2 className="text-[17px] font-semibold text-ink">{t('collections.up.dayList', { date: formatDate(date) })}</h2>
                    {rows.data.map((r) => (
                        <StudentCard key={r.student_id} row={r} can={can3} selected={false} future onRemind={(x) => setRemind([x])} onPromise={setPromise} />
                    ))}
                    {rows.data.length === 0 ? <Card><EmptyState title={t('collections.up.nothing')} compact /></Card> : null}
                    {rows.meta.last_page > 1 ? (
                        <div className="flex items-center justify-between gap-2">
                            <Button disabled={rows.meta.current_page <= 1} onClick={() => go({ page: rows.meta.current_page - 1 })}>{t('collections.prev')}</Button>
                            <span className="text-[13px] text-ink-3 tabular-nums">{rows.meta.current_page} / {rows.meta.last_page}</span>
                            <Button disabled={rows.meta.current_page >= rows.meta.last_page} onClick={() => go({ page: rows.meta.current_page + 1 })}>{t('collections.next')}</Button>
                        </div>
                    ) : null}
                </aside>
            </div>
            <RemindModal rows={remind ?? []} open={remind !== null} onClose={() => setRemind(null)} />
            <PromiseModal key={promise?.student_id} row={promise} open={promise !== null} onClose={() => setPromise(null)} />
            <p className="sr-only">{today}</p>
        </AppLayout>
    );
}
