import { useState } from 'react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { compactNumber, niceMax } from '@/components/dashboard/format';
import { useElementWidth } from '@/components/dashboard/useElementWidth';
import { TONE } from '@/components/dashboard/charts/palette';
import type { Series } from '@/components/dashboard/charts/AreaChart';

interface Props {
    labels: string[];
    series: Series[];
    label: string;
    height?: number;
    format?: (n: number) => string;
    /** Tap/click a column group (e.g. to drill down). */
    onSelect?: (index: number) => void;
}

/** Grouped vertical bars (e.g. fee due vs collected per month). SVG, RTL mirrored, hover/tap tooltip, hidden data table for screen readers. */
export function BarChart({ labels, series, label, height = 200, format = (n) => compactNumber(n), onSelect }: Props) {
    const { isRtl } = useT();
    const [ref, width] = useElementWidth<HTMLDivElement>();
    const [active, setActive] = useState<number | null>(null);
    const n = labels.length;
    const axis = 44;
    const padT = 12;
    const padB = 24;
    const plotW = Math.max(40, width - axis - 8);
    const plotH = height - padT - padB;
    const max = niceMax(Math.max(0, ...series.flatMap((s) => s.values)));
    const slot = plotW / n;
    const inner = Math.min(slot * 0.78, 14 * series.length + 6);
    const bw = Math.max(3, (inner - (series.length - 1) * 2) / series.length);
    const left = isRtl ? 0 : axis;
    const gx = (i: number) => left + (isRtl ? (n - 1 - i) : i) * slot + slot / 2;
    const y = (v: number) => padT + plotH - (v / max) * plotH;
    const ticks = [0, 0.5, 1].map((f) => f * max);

    return (
        <div ref={ref} className="relative" dir="ltr">
            <svg width={width} height={height} role="img" aria-label={label} className="overflow-visible" onPointerLeave={() => setActive(null)}>
                {ticks.map((tv, i) => (
                    <g key={i}>
                        <line x1={left} x2={left + plotW} y1={y(tv)} y2={y(tv)} className="stroke-line" strokeDasharray={i === 0 ? undefined : '3 4'} />
                        <text x={isRtl ? width - 4 : axis - 8} y={y(tv) + 4} textAnchor="end" className="fill-ink-3 text-[11px] tabular-nums">
                            {format(tv)}
                        </text>
                    </g>
                ))}
                {labels.map((l, i) => (
                    <g key={i} onPointerEnter={() => setActive(i)} onPointerDown={() => setActive(i)} onClick={() => onSelect?.(i)} className={onSelect ? 'cursor-pointer' : undefined}>
                        <rect x={gx(i) - slot / 2} y={padT} width={slot} height={plotH + padB} fill="transparent" />
                        {active === i ? <rect x={gx(i) - slot / 2 + 1} y={padT} width={slot - 2} height={plotH} rx={6} className="fill-hover" /> : null}
                        {series.map((s, si) => {
                            const v = s.values[i] ?? 0;
                            const h = Math.max(v > 0 ? 2 : 0, (v / max) * plotH);
                            return <rect key={s.key} x={gx(i) - inner / 2 + si * (bw + 2)} y={padT + plotH - h} width={bw} height={h} rx={Math.min(4, bw / 2)} className={TONE[s.tone ?? (si === 0 ? 'accent' : 'success')].fill} />;
                        })}
                        <text x={gx(i)} y={height - 6} textAnchor="middle" className={cn('text-[11px]', active === i ? 'fill-ink' : 'fill-ink-3')}>
                            {l}
                        </text>
                    </g>
                ))}
            </svg>
            {active !== null ? (
                <div role="status" className="pointer-events-none absolute top-0 z-10 min-w-28 -translate-x-1/2 rounded-xl bg-surface px-3 py-2 text-[12px] shadow-[var(--shadow-md)]" style={{ left: Math.max(60, Math.min(width - 60, gx(active))) }} dir={isRtl ? 'rtl' : 'ltr'}>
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
