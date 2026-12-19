import { useState } from 'react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { digits } from '@/lib/format';

export interface HeatRow {
    key: string;
    label: string;
    sub?: string;
    capacity: number;
    cells: number[];
}

interface Props {
    columns: string[];
    rows: HeatRow[];
    label: string;
    /** Tooltip / aria text for one cell. */
    describe: (row: HeatRow, column: string, used: number) => string;
}

/** Occupancy heat map (rooms x time slots): cell colour = seats used / capacity (empty .. full, red when over capacity). Scrolls sideways on phones. */
export function HeatMap({ columns, rows, label, describe }: Props) {
    const { isRtl } = useT();
    const [tip, setTip] = useState<{ text: string; x: number; y: number } | null>(null);
    const labelW = 112;
    const cell = 40;
    const gap = 3;
    const head = 40;
    const width = labelW + columns.length * (cell + gap);
    const height = head + rows.length * (cell + gap);
    const fillFor = (used: number, cap: number) => {
        if (used <= 0) return { className: 'fill-surface-3', opacity: 1 };
        const ratio = cap > 0 ? used / cap : 1;
        if (ratio > 1) return { className: 'fill-danger-solid', opacity: 1 };
        return { className: 'fill-accent-solid', opacity: 0.22 + Math.min(1, ratio) * 0.78 };
    };

    return (
        <div className="relative overflow-x-auto pb-1" dir="ltr">
            <svg width={width} height={height} role="img" aria-label={label} className="block max-w-none" onPointerLeave={() => setTip(null)}>
                {columns.map((c, i) => (
                    <text key={c} x={labelW + i * (cell + gap) + cell / 2} y={head - 12} textAnchor="middle" className="fill-ink-3 text-[10px]">
                        {digits(c.split(' ')[0] ?? c)}
                    </text>
                ))}
                {rows.map((r, ri) => (
                    <g key={r.key}>
                        <text x={isRtl ? labelW - 6 : 0} y={head + ri * (cell + gap) + cell / 2 - (r.sub ? 2 : -4)} textAnchor={isRtl ? 'end' : 'start'} className="fill-ink text-[12px] font-medium">
                            {r.label.length > 15 ? `${r.label.slice(0, 14)}…` : r.label}
                        </text>
                        {r.sub ? (
                            <text x={isRtl ? labelW - 6 : 0} y={head + ri * (cell + gap) + cell / 2 + 12} textAnchor={isRtl ? 'end' : 'start'} className="fill-ink-3 text-[10px]">
                                {r.sub}
                            </text>
                        ) : null}
                        {r.cells.map((used, ci) => {
                            const f = fillFor(used, r.capacity);
                            const x = labelW + ci * (cell + gap);
                            const y = head + ri * (cell + gap);
                            const text = describe(r, columns[ci] ?? '', used);
                            return (
                                <g key={ci} onPointerEnter={(e) => setTip({ text, x: e.clientX, y: e.clientY })} onPointerMove={(e) => setTip({ text, x: e.clientX, y: e.clientY })}>
                                    <title>{text}</title>
                                    <rect x={x} y={y} width={cell} height={cell} rx={8} className={f.className} fillOpacity={f.opacity} />
                                    <text x={x + cell / 2} y={y + cell / 2 + 4} textAnchor="middle" className={cn('text-[11px] font-semibold tabular-nums', used > 0 && f.opacity > 0.6 ? 'fill-white' : 'fill-ink-2')}>
                                        {used > 0 ? digits(String(used)) : ''}
                                    </text>
                                </g>
                            );
                        })}
                    </g>
                ))}
            </svg>
            {tip ? (
                <div role="status" className="pointer-events-none fixed z-50 max-w-56 rounded-xl bg-surface px-3 py-2 text-[12px] text-ink shadow-[var(--shadow-md)]" style={{ left: tip.x + 12, top: tip.y + 12 }}>
                    {tip.text}
                </div>
            ) : null}
        </div>
    );
}
