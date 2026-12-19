import { Link } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { Skeleton } from '@/components/ui';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';
import { RowActions } from '@/components/datalist/RowActions';
import type { Selection } from '@/components/datalist/DataTable';
import type { DataListColumn, RowAction } from '@/components/datalist/types';

interface Props<T> {
    title: string;
    columns: ReadonlyArray<DataListColumn<T>>;
    rows: ReadonlyArray<T>;
    rowKey: (row: T) => string;
    rowHref?: (row: T) => string;
    onActivate?: (row: T) => void;
    rowActions?: (row: T) => RowAction[];
    selection?: Selection;
    loading: boolean;
}

/** Phone layout: one card per row (iOS grouped-list look). Column `card` roles decide where each value lands. */
export function DataCards<T>({ title, columns, rows, rowKey, rowHref, onActivate, rowActions, selection, loading }: Props<T>) {
    const role = (r: DataListColumn<T>['card']) => columns.filter((c) => (c.card ?? 'meta') === r);
    const titleCol = role('title')[0] ?? columns[0];
    const subtitle = role('subtitle')[0];
    const badge = role('badge')[0];
    const meta = columns.filter((c) => (c.card ?? 'meta') === 'meta' && c !== titleCol).slice(0, 4);

    if (loading && rows.length === 0) {
        return (
            <ul aria-hidden className="flex flex-col gap-2.5 p-3">
                {Array.from({ length: 4 }, (_, i) => (
                    <li key={i} className="rounded-2xl bg-surface-2 p-4">
                        <Skeleton className="h-4 w-2/3" />
                        <Skeleton className="mt-3 h-3 w-full" />
                    </li>
                ))}
            </ul>
        );
    }

    return (
        <ul aria-label={title} aria-busy={loading} className={cn('flex flex-col gap-2.5 p-3', loading && 'opacity-55')}>
            {rows.map((row) => {
                const k = rowKey(row);
                const href = rowHref?.(row);
                const heading = titleCol?.cell(row);
                const on = selection?.selected.has(k) ?? false;
                return (
                    <li key={k} className={cn('relative rounded-2xl bg-surface-2 p-4 transition active:scale-[0.99]', on && 'ring-2 ring-[var(--accent-solid)]')}>
                        <div className="flex items-start gap-3">
                            {selection ? (
                                <input type="checkbox" aria-label={t('list.selectRow')} checked={on} onChange={() => selection.toggle(k)} className="relative z-[1] mt-1 size-5 shrink-0 accent-[var(--accent-solid)]" />
                            ) : null}
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[16px] font-semibold text-ink">
                                    {href ? (
                                        <Link href={href} className="after:absolute after:inset-0 after:rounded-2xl after:content-['']">{heading}</Link>
                                    ) : onActivate ? (
                                        <button type="button" onClick={() => onActivate(row)} className="text-start after:absolute after:inset-0 after:rounded-2xl after:content-['']">{heading}</button>
                                    ) : (
                                        heading
                                    )}
                                </p>
                                {subtitle ? <p className="mt-0.5 truncate text-[13px] text-ink-3">{subtitle.cell(row)}</p> : null}
                            </div>
                            {badge ? <div className="shrink-0">{badge.cell(row)}</div> : null}
                            {rowActions ? (
                                <div className="relative z-[1] -me-2 -mt-1 shrink-0">
                                    <RowActions actions={rowActions(row)} />
                                </div>
                            ) : href || onActivate ? (
                                <ChevronRight className="mt-1 size-4 shrink-0 text-ink-3 rtl:rotate-180" aria-hidden />
                            ) : null}
                        </div>
                        {meta.length ? (
                            <dl className="mt-3 grid grid-cols-2 gap-x-3 gap-y-2 text-[13px]">
                                {meta.map((c) => (
                                    <div key={c.key} className="min-w-0">
                                        <dt className="text-[11px] text-ink-3">{c.header}</dt>
                                        <dd className="truncate text-ink">{c.cell(row)}</dd>
                                    </div>
                                ))}
                            </dl>
                        ) : null}
                    </li>
                );
            })}
        </ul>
    );
}
