import { useId, useState, type KeyboardEvent, type PointerEvent } from 'react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { compactNumber, niceMax } from '@/components/dashboard/format';
import { useElementWidth } from '@/components/dashboard/useElementWidth';
import { TONE, type ChartTone } from '@/components/dashboard/charts/palette';

export interface Series {
    key: string;
    label: string;
    values: number[];
    tone?: ChartTone;
}

interface Props {
    labels: string[];
    series: Series[];
    /** Accessible name; the data is also exposed as a hidden table. */
    label: string;
    height?: number;
    format?: (n: number) => string;
    /** Fill the area under the first series. */
    area?: boolean;
    /** Show only every n-th x label (daily series). */
    labelEvery?: number;
}

/** Dependency-free SVG line/area chart: responsive (measures its box), RTL mirrored, keyboard + touch tooltip, light/dark via tokens. */
export function AreaChart({ labels, series, label, height = 200, format = (n) => compactNumber(n), area = true, labelEvery = 1 }: Props) {
    const { isRtl } = useT();
    const [ref, width] = useElementWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);
    const gid = useId();
    const n = labels.length;
    const padL = 8;
    const padR = 8;
    const padT = 12;
    const padB = 24;
    const axis = 44;
    const plotW = Math.max(40, width - axis - padL - padR);
    const plotH = height - padT - padB;
    const max = niceMax(Math.max(0, ...series.flatMap((s) => s.values)));
    const left = isRtl ? 0 : axis;
    const x = (i: number) => {
        const t = n <= 1 ? 0.5 : i / (n - 1);
        return left + padL + (isRtl ? 1 - t : t) * plotW;
    };
    const y = (v: number) => padT + plotH - (v / max) * plotH;
    const ticks = [0, 0.25, 0.5, 0.75, 1].map((f) => f * max);
    const line = (vals: number[]) => vals.map((v, i) => `${i === 0 ? 'M' : 'L'}${x(i).toFixed(1)},${y(v).toFixed(1)}`).join(' ');
    const areaPath = (vals: number[]) => `${line(vals)} L${x(n - 1).toFixed(1)},${y(0).toFixed(1)} L${x(0).toFixed(1)},${y(0).toFixed(1)} Z`;

    const nearest = (clientX: number, rect: DOMRect) => {
        let best = 0;
        let bestD = Infinity;
        for (let i = 0; i < n; i++) {
            const d = Math.abs(x(i) - (clientX - rect.left));
            if (d < bestD) {
                bestD = d;
                best = i;
            }
        }
        return best;
    };
    const onMove = (e: PointerEvent<SVGSVGElement>) => setActive(nearest(e.clientX, e.currentTarget.getBoundingClientRect()));
    const onKey = (e: KeyboardEvent<SVGSVGElement>) => {
        const step = e.key === 'ArrowRight' ? (isRtl ? -1 : 1) : e.key === 'ArrowLeft' ? (isRtl ? 1 : -1) : 0;
        if (step !== 0) {
            e.preventDefault();
            setActive((a) => Math.max(0, Math.min(n - 1, (a ?? (step > 0 ? -1 : n)) + step)));
        } else if (e.key === 'Escape') setActive(null);
    };

    return (
        <div ref={ref} className="relative" dir="ltr">
            <svg
                width={width}
                height={height}
                role="img"
                aria-label={label}
                tabIndex={0}
                onPointerMove={onMove}
                onPointerDown={onMove}
                onPointerLeave={() => setActive(null)}
                onKeyDown={onKey}
                onBlur={() => setActive(null)}
                className="touch-pan-y overflow-visible rounded-lg outline-none focus-visible:shadow-[var(--ring)]"
            >
                <defs>
                    {series.map((s) => (
                        <linearGradient key={s.key} id={`${gid}-${s.key}`} x1="0" y1="0" x2="0" y2="1">
                            <stop offset="0%" stopColor="currentColor" stopOpacity="0.28" />
                            <stop offset="100%" stopColor="currentColor" stopOpacity="0.02" />
                        </linearGradient>
                    ))}
                </defs>
                {ticks.map((tv, i) => (
                    <g key={i}>
                        <line x1={left + padL} x2={left + padL + plotW} y1={y(tv)} y2={y(tv)} className="stroke-line" strokeDasharray={i === 0 ? undefined : '3 4'} />
                        <text x={isRtl ? width - 4 : axis - 4} y={y(tv) + 4} textAnchor="end" className="fill-ink-3 text-[11px] tabular-nums">
                            {format(tv)}
                        </text>
                    </g>
                ))}
                {labels.map((l, i) =>
                    i % labelEvery === 0 || i === n - 1 ? (
                        <text key={i} x={x(i)} y={height - 6} textAnchor="middle" className="fill-ink-3 text-[11px]">
                            {l}
                        </text>
                    ) : null,
                )}
                {series.map((s, si) => {
                    const tone = TONE[s.tone ?? (si === 0 ? 'accent' : 'success')];
                    return (
                        <g key={s.key} className={tone.text}>
                            {area && si === 0 ? <path d={areaPath(s.values)} fill={`url(#${gid}-${s.key})`} /> : null}
                            <path d={line(s.values)} fill="none" className={tone.stroke} strokeWidth={2.25} strokeLinejoin="round" strokeLinecap="round" />
                            {active !== null ? <circle cx={x(active)} cy={y(s.values[active] ?? 0)} r={4.5} className={cn(tone.fill, 'stroke-surface')} strokeWidth={2} /> : null}
                        </g>
                    );
                })}
                {active !== null ? <line x1={x(active)} x2={x(active)} y1={padT} y2={padT + plotH} className="stroke-line-strong" /> : null}
            </svg>
            {active !== null ? (
                <div
                    role="status"
                    className="pointer-events-none absolute top-0 z-10 min-w-24 -translate-x-1/2 rounded-xl bg-surface px-3 py-2 text-[12px] shadow-[var(--shadow-md)]"
                    style={{ left: Math.max(56, Math.min(width - 56, x(active))) }}
                    dir={isRtl ? 'rtl' : 'ltr'}
                >
                    <p className="font-semibold text-ink">{labels[active]}</p>
                    {series.map((s, si) => (
                        <p key={s.key} className="flex items-center gap-1.5 text-ink-2">
                            <span className={cn('size-2 rounded-full', TONE[s.tone ?? (si === 0 ? 'accent' : 'success')].bg)} aria-hidden />
                            <span>{s.label}</span>
                            <span className="ms-auto ps-3 font-semibold text-ink tabular-nums">{format(s.values[active] ?? 0)}</span>
                        </p>
                    ))}
                </div>
            ) : null}
            <table className="sr-only">
                <caption>{label}</caption>
                <thead>
                    <tr>
                        <th scope="col" />
                        {series.map((s) => (
                            <th key={s.key} scope="col">{s.label}</th>
                        ))}
                    </tr>
                </thead>
                <tbody>
                    {labels.map((l, i) => (
                        <tr key={i}>
                            <th scope="row">{l}</th>
                            {series.map((s) => (
                                <td key={s.key}>{format(s.values[i] ?? 0)}</td>
                            ))}
                        </tr>
                    ))}
                </tbody>
            </table>
        </div>
    );
}
