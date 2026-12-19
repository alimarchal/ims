import { useEffect, useMemo, useState } from 'react';
import { ChevronLeft, ChevronRight } from 'lucide-react';
import { Button, IconButton, SegmentedControl } from '@/components/ui';
import { cn } from '@/lib/cn';
import { digits, formatDate } from '@/lib/format';
import { useT, type MessageKey } from '@/lib/i18n';

export interface CalAppt {
    id: string; kind: string; status: string; contact_name: string; date: string; time: string; duration: number; staff: string | null; room: string | null;
}

interface Props {
    view: 'day' | 'week';
    /** First visible day (YYYY-MM-DD, Monday for the week view). */
    from: string;
    today: string;
    appointments: CalAppt[];
    onView: (v: 'day' | 'week') => void;
    onNavigate: (date: string) => void;
    onOpen: (a: CalAppt) => void;
    /** Empty slot clicked / tapped. */
    onSlot?: (date: string, time: string) => void;
}

const KIND_CLASS: Record<string, string> = {
    counselling: 'bg-accent-soft text-accent border-accent',
    visit: 'bg-info-soft text-info border-info',
    demo_class: 'bg-success-soft text-success border-success',
    fee_followup: 'bg-warning-soft text-warning border-warning',
};

const ROW = 56; // px per hour in the grid
const pad = (n: number) => String(n).padStart(2, '0');
const addDays = (iso: string, n: number) => {
    const d = new Date(`${iso}T00:00:00`);
    d.setDate(d.getDate() + n);
    return `${d.getFullYear()}-${pad(d.getMonth() + 1)}-${pad(d.getDate())}`;
};
const minutes = (hhmm: string) => Number(hhmm.slice(0, 2)) * 60 + Number(hhmm.slice(3, 5));

/** Lightweight offline calendar: week / day time grid on tablets and desktops, a day-by-day agenda list on phones. RTL aware (logical properties only). */
export function Calendar({ view, from, today, appointments, onView, onNavigate, onOpen, onSlot }: Props) {
    const { t, locale } = useT();
    const [phone, setPhone] = useState(false);
    useEffect(() => {
        const mq = window.matchMedia('(max-width: 767px)');
        const sync = () => setPhone(mq.matches);
        sync();
        mq.addEventListener('change', sync);
        return () => mq.removeEventListener('change', sync);
    }, []);

    const days = useMemo(() => Array.from({ length: view === 'day' ? 1 : 7 }, (_, i) => addDays(from, i)), [view, from]);
    const byDay = useMemo(() => {
        const m: Record<string, CalAppt[]> = {};
        for (const a of appointments) (m[a.date] ??= []).push(a);
        return m;
    }, [appointments]);

    const bounds = useMemo(() => {
        let lo = 8 * 60;
        let hi = 20 * 60;
        for (const a of appointments) {
            lo = Math.min(lo, Math.floor(minutes(a.time) / 60) * 60);
            hi = Math.max(hi, Math.ceil((minutes(a.time) + a.duration) / 60) * 60);
        }
        return { lo, hi: Math.min(hi, 24 * 60) };
    }, [appointments]);
    const hours = Array.from({ length: (bounds.hi - bounds.lo) / 60 }, (_, i) => bounds.lo / 60 + i);

    const weekday = (iso: string) => new Intl.DateTimeFormat(locale === 'ur' ? 'ur-PK' : 'en-GB', { weekday: 'short' }).format(new Date(`${iso}T00:00:00`));
    const title = view === 'day' ? formatDate(from) : `${formatDate(days[0] ?? from)} - ${formatDate(days[6] ?? from)}`;
    const step = view === 'day' ? 1 : 7;

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-2">
                <div className="flex items-center gap-1">
                    <IconButton label={t('crm.cal.prev')} icon={<ChevronLeft className="size-4 rtl:rotate-180" />} onClick={() => onNavigate(addDays(from, -step))} />
                    <Button variant="secondary" size="sm" onClick={() => onNavigate(today)}>{t('crm.cal.today')}</Button>
                    <IconButton label={t('crm.cal.next')} icon={<ChevronRight className="size-4 rtl:rotate-180" />} onClick={() => onNavigate(addDays(from, step))} />
                </div>
                <h2 className="order-last w-full text-[15px] font-semibold tabular-nums sm:order-none sm:w-auto sm:min-w-0 sm:flex-1 sm:truncate sm:text-[16px]">{title}</h2>
                <SegmentedControl<'day' | 'week'> label={t('crm.cal.view')} value={view} onChange={onView} size="sm" options={[{ value: 'day', label: t('crm.cal.day') }, { value: 'week', label: t('crm.cal.week') }]} />
            </div>

            {phone ? (
                <Agenda days={days} byDay={byDay} today={today} weekday={weekday} onOpen={onOpen} onSlot={onSlot} />
            ) : (
                <div className="overflow-x-auto rounded-2xl bg-surface shadow-[var(--shadow-sm)]" role="grid" aria-label={t('crm.appt.calendar')}>
                    <div className="grid min-w-[44rem]" style={{ gridTemplateColumns: `3.5rem repeat(${days.length}, minmax(0, 1fr))` }}>
                        <div className="sticky top-0 z-10 border-b border-line bg-surface" />
                        {days.map((d) => (
                            <div key={d} role="columnheader" className={cn('sticky top-0 z-10 border-b border-s border-line bg-surface px-2 py-2 text-center', d === today && 'bg-accent-soft')}>
                                <p className="text-[12px] text-ink-3">{weekday(d)}</p>
                                <p className={cn('text-[16px] font-semibold tabular-nums', d === today && 'text-accent')}>{digits(String(Number(d.slice(8))))}</p>
                            </div>
                        ))}
                        <div className="relative" style={{ height: hours.length * ROW }}>
                            {hours.map((h, i) => (
                                <span key={h} className="absolute end-2 -translate-y-1/2 text-[11px] text-ink-3 tabular-nums" style={{ top: i * ROW }} dir="ltr">{i === 0 ? '' : `${pad(h)}:00`}</span>
                            ))}
                        </div>
                        {days.map((d) => (
                            <DayColumn key={d} date={d} today={today} appts={byDay[d] ?? []} lo={bounds.lo} hours={hours} onOpen={onOpen} onSlot={onSlot} />
                        ))}
                    </div>
                </div>
            )}
        </div>
    );
}

function layout(items: CalAppt[]): { a: CalAppt; lane: number; lanes: number }[] {
    const sorted = [...items].sort((x, y) => minutes(x.time) - minutes(y.time));
    const out: { a: CalAppt; lane: number; lanes: number; end: number }[] = [];
    let cluster: typeof out = [];
    let clusterEnd = -1;
    const flush = () => {
        const lanes = Math.max(1, ...cluster.map((c) => c.lane + 1));
        cluster.forEach((c) => (c.lanes = lanes));
        out.push(...cluster);
        cluster = [];
    };
    for (const a of sorted) {
        const start = minutes(a.time);
        if (cluster.length && start >= clusterEnd) flush();
        const used = new Set(cluster.filter((c) => c.end > start).map((c) => c.lane));
        let lane = 0;
        while (used.has(lane)) lane++;
        cluster.push({ a, lane, lanes: 1, end: start + a.duration });
        clusterEnd = Math.max(clusterEnd, start + a.duration);
    }
    flush();
    return out;
}

function DayColumn({ date, today, appts, lo, hours, onOpen, onSlot }: { date: string; today: string; appts: CalAppt[]; lo: number; hours: number[]; onOpen: (a: CalAppt) => void; onSlot?: (d: string, time: string) => void }) {
    const { t } = useT();
    const placed = useMemo(() => layout(appts.filter((a) => a.status !== 'cancelled')), [appts]);
    return (
        <div role="gridcell" className={cn('relative border-s border-line', date === today && 'bg-accent-soft/30')} style={{ height: hours.length * ROW }}>
            {hours.map((h, i) => (
                <button key={h} type="button" disabled={!onSlot} aria-label={`${date} ${pad(h)}:00`} onClick={() => onSlot?.(date, `${pad(h)}:00`)}
                    className="absolute inset-x-0 border-t border-line/70 transition hover:bg-hover focus-visible:bg-hover disabled:cursor-default disabled:hover:bg-transparent" style={{ top: i * ROW, height: ROW }} />
            ))}
            {placed.map(({ a, lane, lanes }) => {
                const top = ((minutes(a.time) - lo) / 60) * ROW;
                const height = Math.max(22, (a.duration / 60) * ROW - 2);
                return (
                    <button key={a.id} type="button" onClick={() => onOpen(a)}
                        className={cn('absolute overflow-hidden rounded-[8px] border-s-[3px] px-1.5 py-0.5 text-start text-[12px] leading-tight shadow-[var(--shadow-xs)] transition hover:brightness-95', KIND_CLASS[a.kind] ?? 'bg-active', a.status === 'done' && 'opacity-60', a.status === 'no_show' && 'bg-danger-soft text-danger border-danger')}
                        style={{ top, height, insetInlineStart: `${(lane / lanes) * 100}%`, width: `calc(${100 / lanes}% - 2px)` }}
                        title={`${a.time} ${a.contact_name} (${t(`crm.appt.kind.${a.kind}` as MessageKey)})`}>
                        <span className="block truncate font-semibold" dir="auto">{a.contact_name}</span>
                        {height > 34 ? <span className="block truncate opacity-80"><span dir="ltr" className="tabular-nums">{a.time}</span> · {t(`crm.appt.kind.${a.kind}` as MessageKey)}</span> : null}
                    </button>
                );
            })}
        </div>
    );
}

function Agenda({ days, byDay, today, weekday, onOpen, onSlot }: { days: string[]; byDay: Record<string, CalAppt[]>; today: string; weekday: (d: string) => string; onOpen: (a: CalAppt) => void; onSlot?: (d: string, time: string) => void }) {
    const { t } = useT();
    return (
        <div className="flex flex-col gap-3">
            {days.map((d) => {
                const items = [...(byDay[d] ?? [])].sort((a, b) => a.time.localeCompare(b.time));
                return (
                    <section key={d} className={cn('rounded-2xl bg-surface p-3 shadow-[var(--shadow-sm)]', d === today && 'ring-1 ring-accent')}>
                        <header className="mb-1 flex items-center justify-between">
                            <h3 className={cn('text-[14px] font-semibold', d === today && 'text-accent')}>{weekday(d)} · {formatDate(d)}</h3>
                            {onSlot ? <button type="button" className="text-[13px] font-medium text-accent" onClick={() => onSlot(d, '10:00')}>+ {t('crm.appt.add')}</button> : null}
                        </header>
                        {items.length === 0 ? <p className="py-1 text-[13px] text-ink-3">{t('crm.cal.free')}</p> : (
                            <ul className="divide-y divide-line">
                                {items.map((a) => (
                                    <li key={a.id}>
                                        <button type="button" onClick={() => onOpen(a)} className="flex w-full items-center gap-3 py-2.5 text-start">
                                            <span className="w-12 shrink-0 text-[15px] font-semibold tabular-nums" dir="ltr">{a.time}</span>
                                            <span className={cn('h-9 w-1 shrink-0 rounded-full', (KIND_CLASS[a.kind] ?? '').split(' ')[2]?.replace('border-', 'bg-') ?? 'bg-ink-3')} aria-hidden />
                                            <span className="min-w-0 flex-1">
                                                <span className={cn('block truncate text-[14px] font-medium', a.status === 'cancelled' && 'line-through opacity-60')} dir="auto">{a.contact_name}</span>
                                                <span className="block truncate text-[12px] text-ink-3">{t(`crm.appt.kind.${a.kind}` as MessageKey)} · {a.duration} {t('crm.min')}{a.staff ? ` · ${a.staff}` : ''}</span>
                                            </span>
                                            <span className="text-[12px] text-ink-3">{t(`crm.appt.status.${a.status}` as MessageKey)}</span>
                                        </button>
                                    </li>
                                ))}
                            </ul>
                        )}
                    </section>
                );
            })}
        </div>
    );
}
