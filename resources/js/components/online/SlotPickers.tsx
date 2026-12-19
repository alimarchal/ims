import { useT } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import { Skeleton } from '@/components/ui';

export interface DayOption { date: string; free: number }
export interface SlotOption { time: string; free: number }

const day = (iso: string, locale: string, opts: Intl.DateTimeFormatOptions) => new Date(`${iso}T12:00:00`).toLocaleDateString(locale === 'ur' ? 'ur-PK' : 'en-GB', opts);

/** Horizontal strip of the next bookable days (swipe on phones); days without a free slot are shown but disabled. */
export function DayPicker({ days, value, onChange }: { days: DayOption[] | null; value: string; onChange: (date: string) => void }) {
    const { t, locale } = useT();
    if (days === null) return <div className="flex gap-2">{[0, 1, 2, 3, 4].map((i) => <Skeleton key={i} className="h-[68px] w-[64px] shrink-0 rounded-[14px]" />)}</div>;
    if (!days.some((d) => d.free > 0)) return <p className="text-[14px] text-ink-2">{t('online.pub.noDays')}</p>;
    return (
        <div role="radiogroup" aria-label={t('online.pub.day')} className="-mx-1 flex snap-x gap-2 overflow-x-auto px-1 pb-1 [scrollbar-width:thin]">
            {days.map((d) => {
                const on = value === d.date;
                const off = d.free < 1;
                return (
                    <button key={d.date} type="button" role="radio" aria-checked={on} disabled={off} onClick={() => onChange(d.date)} data-date={d.date}
                        className={cn('flex w-[64px] shrink-0 snap-start flex-col items-center rounded-[14px] border py-2 transition disabled:opacity-35',
                            on ? 'border-transparent bg-accent-solid text-white shadow-[var(--shadow-sm)]' : 'border-line bg-surface text-ink hover:bg-hover')}>
                        <span className={cn('text-[11px] font-medium uppercase', on ? 'text-white/85' : 'text-ink-3')}>{day(d.date, locale, { weekday: 'short' })}</span>
                        <span className="text-[20px] leading-tight font-bold tabular-nums">{day(d.date, 'en', { day: 'numeric' })}</span>
                        <span className={cn('text-[11px]', on ? 'text-white/85' : 'text-ink-3')}>{off ? t('online.pub.closed') : day(d.date, locale, { month: 'short' })}</span>
                    </button>
                );
            })}
        </div>
    );
}

/** Grid of times; full ones are disabled, the remaining seats show under each time. */
export function SlotPicker({ slots, value, onChange }: { slots: SlotOption[] | null; value: string; onChange: (time: string) => void }) {
    const { t } = useT();
    if (slots === null) return <div className="grid grid-cols-3 gap-2 sm:grid-cols-4">{[0, 1, 2, 3, 4, 5].map((i) => <Skeleton key={i} className="h-12 rounded-[12px]" />)}</div>;
    if (!slots.some((s) => s.free > 0)) return <p className="text-[14px] text-ink-2">{t('online.pub.noSlots')}</p>;
    const label = (hm: string) => {
        const [h = 0, m = 0] = hm.split(':').map(Number);
        return `${((h + 11) % 12) + 1}:${String(m).padStart(2, '0')} ${h < 12 ? 'AM' : 'PM'}`;
    };
    return (
        <div role="radiogroup" aria-label={t('online.pub.time')} className="grid grid-cols-3 gap-2 sm:grid-cols-4">
            {slots.map((s) => {
                const on = value === s.time;
                return (
                    <button key={s.time} type="button" role="radio" aria-checked={on} disabled={s.free < 1} onClick={() => onChange(s.time)} data-time={s.time}
                        className={cn('flex min-h-12 flex-col items-center justify-center rounded-[12px] border px-1 py-1.5 transition disabled:opacity-35',
                            on ? 'border-transparent bg-accent-solid text-white' : 'border-line bg-surface text-ink hover:bg-hover')}>
                        <span dir="ltr" className="text-[15px] font-semibold tabular-nums">{label(s.time)}</span>
                        <span className={cn('text-[11px]', on ? 'text-white/85' : 'text-ink-3')}>{s.free < 1 ? t('online.pub.full') : t('online.pub.left', { n: s.free })}</span>
                    </button>
                );
            })}
        </div>
    );
}
