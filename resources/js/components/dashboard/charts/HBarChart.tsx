import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/format';
import { TONE, type ChartTone } from '@/components/dashboard/charts/palette';

export interface HBarRow {
    key: string;
    label: string;
    value: number;
    display?: string;
    tone?: ChartTone;
    href?: string;
}

/** Ranked horizontal bars: labels are real text (wrap/truncate, Urdu safe), bars are SVG rects scaled to the largest value. */
export function HBarChart({ rows, label, tone = 'accent', empty }: { rows: HBarRow[]; label: string; tone?: ChartTone; empty?: string }) {
    const max = Math.max(1, ...rows.map((r) => r.value));
    if (rows.length === 0) return <p className="py-6 text-center text-[13px] text-ink-3">{empty}</p>;
    return (
        <ul role="list" aria-label={label} className="space-y-2.5">
            {rows.map((r) => {
                const body = (
                    <>
                        <div className="flex items-baseline justify-between gap-3 text-[13px]">
                            <span className="min-w-0 truncate text-ink-2">{r.label}</span>
                            <span className="shrink-0 font-semibold text-ink tabular-nums">{r.display ?? formatNumber(r.value)}</span>
                        </div>
                        <svg width="100%" height="8" className="mt-1 block" aria-hidden preserveAspectRatio="none">
                            <rect x="0" y="0" width="100%" height="8" rx="4" className="fill-surface-3" />
                            <rect x="0" y="0" width={`${Math.max(r.value > 0 ? 2 : 0, (r.value / max) * 100)}%`} height="8" rx="4" className={TONE[r.tone ?? tone].fill} />
                        </svg>
                    </>
                );
                return (
                    <li key={r.key} className={cn(r.href && 'rounded-lg transition hover:bg-hover')}>
                        {r.href ? <a href={r.href} className="block rounded-lg px-1.5 py-1">{body}</a> : body}
                    </li>
                );
            })}
        </ul>
    );
}
