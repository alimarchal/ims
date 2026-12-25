import { Fragment, type ReactNode } from 'react';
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
    groupBy?: (row: T) => { key: string; label: ReactNode };
}

/** Phone layout: one card per row (iOS grouped-list look). Column `card` roles decide where each value lands. */
export function DataCards<T>({ title, columns, rows, rowKey, rowHref, onActivate, rowActions, selection, loading, groupBy }: Props<T>) {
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
            {rows.map((row, i) => {
                const k = rowKey(row);
                const href = rowHref?.(row);
                const heading = titleCol?.cell(row);
                const name = String(titleCol?.value?.(row) ?? (typeof heading === 'string' ? heading : t('common.view')));
                const on = selection?.selected.has(k) ?? false;
                const group = groupBy?.(row);
                const prev = rows[i - 1];
                return (
                    <Fragment key={k}>
                    {group !== undefined && (prev === undefined || groupBy?.(prev).key !== group.key) ? (
                        <li className="px-1 pt-2 text-[13px] font-semibold text-ink-2">{group.label}</li>
                    ) : null}
                    <li className={cn('relative rounded-2xl bg-surface-2 p-4 transition active:scale-[0.99]', on && 'ring-2 ring-[var(--accent-solid)]')}>
                        {/* beside the text, not around it: a heading may hold a link of its own (links cannot be nested) */}
                        {href ? (
                            <Link href={href} aria-label={name} className="absolute inset-0 z-0 rounded-2xl" />
                        ) : onActivate ? (
                            <button type="button" aria-label={name} onClick={() => onActivate(row)} className="absolute inset-0 z-0 rounded-2xl" />
                        ) : null}
                        <div className="flex items-start gap-3">
                            {selection ? (
                                <input type="checkbox" aria-label={t('list.selectRow')} checked={on} onChange={() => selection.toggle(k)} className="relative z-[1] mt-1 size-5 shrink-0 accent-[var(--accent-solid)]" />
                            ) : null}
                            <div className="min-w-0 flex-1">
                                <p className="truncate text-[16px] font-semibold text-ink">
                                    {heading}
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
                    </Fragment>
                );
            })}
        </ul>
    );
}
