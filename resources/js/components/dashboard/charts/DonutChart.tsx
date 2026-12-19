import { useState, type ReactNode } from 'react';
import { cn } from '@/lib/cn';
import { formatNumber } from '@/lib/format';
import { CATEGORICAL, TONE, type ChartTone } from '@/components/dashboard/charts/palette';

export interface Slice {
    key: string;
    label: string;
    value: number;
    tone?: ChartTone;
    /** Text shown next to the label in the legend instead of the raw value (e.g. money). */
    display?: string;
}

interface Props {
    slices: Slice[];
    label: string;
    center?: ReactNode;
    centerCaption?: string;
    size?: number;
    onSelect?: (key: string) => void;
}

/** SVG donut + legend with values (colour is never the only cue). Segments are keyboard focusable buttons. */
export function DonutChart({ slices, label, center, centerCaption, size = 148, onSelect }: Props) {
    const [hover, setHover] = useState<string | null>(null);
    const data = slices.filter((s) => s.value > 0);
    const total = data.reduce((a, s) => a + s.value, 0);
    const r = size / 2 - 10;
    const c = 2 * Math.PI * r;
    let acc = 0;
    const toneOf = (s: Slice, i: number) => TONE[s.tone ?? CATEGORICAL[i % CATEGORICAL.length]!];

    return (
        <div className="flex flex-wrap items-center gap-x-6 gap-y-4">
            <div className="relative shrink-0" style={{ width: size, height: size }}>
                <svg width={size} height={size} viewBox={`0 0 ${size} ${size}`} role="img" aria-label={label} className="-rotate-90">
                    <circle cx={size / 2} cy={size / 2} r={r} fill="none" className="stroke-surface-3" strokeWidth={14} />
                    {total > 0
                        ? data.map((s, i) => {
                              const len = (s.value / total) * c;
                              const gap = data.length > 1 ? Math.min(3, len / 3) : 0;
                              const el = (
                                  <circle
                                      key={s.key}
                                      cx={size / 2}
                                      cy={size / 2}
                                      r={r}
                                      fill="none"
                                      className={cn(toneOf(s, i).stroke, 'transition-opacity', hover && hover !== s.key ? 'opacity-35' : undefined, onSelect ? 'cursor-pointer' : undefined)}
                                      strokeWidth={hover === s.key ? 17 : 14}
                                      strokeDasharray={`${Math.max(0, len - gap)} ${c - Math.max(0, len - gap)}`}
                                      strokeDashoffset={-acc}
                                      onPointerEnter={() => setHover(s.key)}
                                      onPointerLeave={() => setHover(null)}
                                      onClick={() => onSelect?.(s.key)}
                                  />
                              );
                              acc += len;
                              return el;
                          })
                        : null}
                </svg>
                <div className="pointer-events-none absolute inset-0 grid place-items-center text-center">
                    <div>
                        <p className="text-[22px] leading-tight font-semibold text-ink tabular-nums">{center ?? formatNumber(total)}</p>
                        {centerCaption ? <p className="text-[11px] text-ink-3">{centerCaption}</p> : null}
                    </div>
                </div>
            </div>
            <ul className="min-w-0 flex-1 basis-40 space-y-1.5 text-[13px]">
                {data.map((s, i) => (
                    <li key={s.key}>
                        <button
                            type="button"
                            disabled={!onSelect}
                            onClick={() => onSelect?.(s.key)}
                            onPointerEnter={() => setHover(s.key)}
                            onPointerLeave={() => setHover(null)}
                            onFocus={() => setHover(s.key)}
                            onBlur={() => setHover(null)}
                            className="flex w-full items-center gap-2 rounded-lg px-1.5 py-1 text-start enabled:hover:bg-hover disabled:cursor-default"
                        >
                            <span className={cn('size-2.5 shrink-0 rounded-full', toneOf(s, i).bg)} aria-hidden />
                            <span className="min-w-0 flex-1 truncate text-ink-2">{s.label}</span>
                            <span className="font-semibold text-ink tabular-nums">{s.display ?? formatNumber(s.value)}</span>
                            <span className="w-9 text-end text-[12px] text-ink-3 tabular-nums">{total > 0 ? `${formatNumber(Math.round((s.value / total) * 100))}%` : ''}</span>
                        </button>
                    </li>
                ))}
            </ul>
        </div>
    );
}
