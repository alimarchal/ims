import { Fragment, useRef, useState, type KeyboardEvent, type ReactNode } from 'react';
import { ArrowDown, ArrowUp, ChevronsUpDown } from 'lucide-react';
import { Skeleton } from '@/components/ui';
import { cn } from '@/lib/cn';
import { t } from '@/lib/i18n';
import { RowActions } from '@/components/datalist/RowActions';
import type { DataListColumn, RowAction } from '@/components/datalist/types';
import type { Density } from '@/components/datalist/prefs';

const SHOW: Record<NonNullable<DataListColumn<unknown>['show']>, string> = { always: '', lg: 'max-lg:hidden', xl: 'max-xl:hidden' };
const ALIGN = { start: 'text-start', end: 'text-end', center: 'text-center' } as const;

export interface Selection {
    selected: ReadonlySet<string>;
    toggle: (key: string) => void;
    setAll: (keys: string[], on: boolean) => void;
}

interface Props<T> {
    title: string;
    columns: ReadonlyArray<DataListColumn<T>>;
    rows: ReadonlyArray<T>;
    rowKey: (row: T) => string;
    sort: string | null;
    onSort: (sortKey: string) => void;
    onActivate?: (row: T) => void;
    rowActions?: (row: T) => RowAction[];
    selection?: Selection;
    density: Density;
    loading: boolean;
    condensed: boolean;
    groupBy?: (row: T) => { key: string; label: ReactNode };
}

/** Desktop / tablet table: sticky frosted header, sortable headers, roving-tabindex keyboard rows, optional checkboxes and row menu. */
export function DataTable<T>({ title, columns, rows, rowKey, sort, onSort, onActivate, rowActions, selection, density, loading, condensed, groupBy }: Props<T>) {
    const [focusIdx, setFocusIdx] = useState(0);
    const body = useRef<HTMLTableSectionElement>(null);

    const focusRow = (i: number) => {
        const list = body.current?.querySelectorAll<HTMLElement>('tr[data-row]');
        list?.[Math.max(0, Math.min(i, (list?.length ?? 1) - 1))]?.focus();
    };
    const onKey = (e: KeyboardEvent<HTMLTableRowElement>, i: number, row: T) => {
        if (e.target !== e.currentTarget) return;
        switch (e.key) {
            case 'ArrowDown': e.preventDefault(); focusRow(i + 1); break;
            case 'ArrowUp': e.preventDefault(); focusRow(i - 1); break;
            case 'Home': e.preventDefault(); focusRow(0); break;
            case 'End': e.preventDefault(); focusRow(rows.length - 1); break;
            case ' ':
                if (selection) { e.preventDefault(); selection.toggle(rowKey(row)); }
                break;
            case 'Enter':
                if (onActivate) { e.preventDefault(); onActivate(row); }
                break;
        }
    };

    const pad = condensed ? 'px-3' : 'px-4';
    const rowH = density === 'compact' ? 'h-10 text-[13px]' : 'h-[52px] text-[14px]';
    const dir = sort?.startsWith('-') ? 'desc' : 'asc';
    const sortName = sort?.replace(/^-/, '') ?? null;
    const keys = rows.map(rowKey);
    const allOn = selection !== undefined && keys.length > 0 && keys.every((k) => selection.selected.has(k));
    const someOn = selection !== undefined && keys.some((k) => selection.selected.has(k));
    const th = 'glass sticky top-0 z-10 border-b border-line py-2.5 text-[12px] font-medium whitespace-nowrap text-ink-3';
    const edge = 'first:ps-4 last:pe-4 sm:first:ps-6 sm:last:pe-6';

    return (
        <div role="region" aria-label={title} aria-busy={loading} tabIndex={rows.length === 0 ? 0 : -1} className="max-h-[calc(100dvh-14rem)] min-h-40 overflow-auto overscroll-contain">
            <table className="w-full border-separate border-spacing-0">
                <caption className="sr-only">{title}</caption>
                <thead>
                    <tr>
                        {selection ? (
                            <th scope="col" className={cn(th, edge, 'w-10')}>
                                <input
                                    type="checkbox"
                                    aria-label={t('list.selectAll')}
                                    checked={allOn}
                                    ref={(el) => {
                                        if (el) el.indeterminate = someOn && !allOn;
                                    }}
                                    onChange={(e) => selection.setAll(keys, e.target.checked)}
                                    className="size-[18px] cursor-pointer accent-[var(--accent-solid)]"
                                />
                            </th>
                        ) : null}
                        {columns.map((c) => {
                            const sorted = c.sortKey !== undefined && sortName === c.sortKey;
                            return (
                                <th
                                    key={c.key}
                                    scope="col"
                                    style={c.width ? { width: c.width } : undefined}
                                    aria-sort={sorted ? (dir === 'asc' ? 'ascending' : 'descending') : c.sortKey ? 'none' : undefined}
                                    className={cn(th, pad, edge, ALIGN[c.align ?? 'start'], SHOW[c.show ?? 'always'])}
                                >
                                    {c.sortKey ? (
                                        <button
                                            type="button"
                                            onClick={() => onSort(c.sortKey as string)}
                                            className={cn('inline-flex items-center gap-1 rounded-md py-0.5 hover:text-ink', c.align === 'end' && 'flex-row-reverse', sorted && 'text-ink')}
                                            aria-label={`${c.header}: ${t('list.sort')}`}
                                        >
                                            {c.header}
                                            {sorted ? dir === 'asc' ? <ArrowUp className="size-3" aria-hidden /> : <ArrowDown className="size-3" aria-hidden /> : <ChevronsUpDown className="size-3 opacity-40" aria-hidden />}
                                        </button>
                                    ) : (
                                        c.header
                                    )}
                                </th>
                            );
                        })}
                        {rowActions ? (
                            <th scope="col" className={cn(th, edge, 'w-12')}>
                                <span className="sr-only">{t('list.actions')}</span>
                            </th>
                        ) : null}
                    </tr>
                </thead>
                <tbody ref={body} className={cn(loading && rows.length > 0 && 'opacity-55 transition-opacity')}>
                    {loading && rows.length === 0
                        ? Array.from({ length: 6 }, (_, i) => (
                              <tr key={`sk-${i}`} aria-hidden>
                                  {selection ? <td className={cn('border-b border-line', edge, rowH)} /> : null}
                                  {columns.map((c) => (
                                      <td key={c.key} className={cn('border-b border-line', pad, edge, rowH, SHOW[c.show ?? 'always'])}>
                                          <Skeleton className="h-3.5 w-3/4" />
                                      </td>
                                  ))}
                                  {rowActions ? <td className={cn('border-b border-line', edge)} /> : null}
                              </tr>
                          ))
                        : rows.map((row, i) => {
                              const k = rowKey(row);
                              const on = selection?.selected.has(k) ?? false;
                              const group = groupBy?.(row);
                              const prev = rows[i - 1];
                              const starts = group !== undefined && (prev === undefined || groupBy?.(prev).key !== group.key);
                              return (
                                  <Fragment key={k}>
                                  {starts ? (
                                      <tr>
                                          <th scope="colgroup" colSpan={columns.length + (selection ? 1 : 0) + (rowActions ? 1 : 0)} className={cn('border-b border-line bg-surface-2 py-2 text-start text-[13px] font-semibold text-ink-2', pad, edge)}>
                                              {group.label}
                                          </th>
                                      </tr>
                                  ) : null}
                                  <tr
                                      data-row
                                      aria-selected={selection ? on : undefined}
                                      tabIndex={i === Math.min(focusIdx, rows.length - 1) ? 0 : -1}
                                      onFocus={() => setFocusIdx(i)}
                                      onKeyDown={(e) => onKey(e, i, row)}
                                      onClick={onActivate ? () => onActivate(row) : undefined}
                                      className={cn('group outline-none focus-visible:[&>td]:bg-accent-soft', onActivate && 'cursor-pointer', on && '[&>td]:bg-accent-soft')}
                                  >
                                      {selection ? (
                                          <td className={cn('border-b border-line group-hover:bg-hover', edge, rowH)} onClick={(e) => e.stopPropagation()}>
                                              <input type="checkbox" aria-label={t('list.selectRow')} checked={on} onChange={() => selection.toggle(k)} className="size-[18px] cursor-pointer accent-[var(--accent-solid)]" />
                                          </td>
                                      ) : null}
                                      {columns.map((c) => (
                                          <td
                                              key={c.key}
                                              className={cn(
                                                  'border-b border-line text-ink group-hover:bg-hover',
                                                  pad,
                                                  edge,
                                                  rowH,
                                                  ALIGN[c.align ?? 'start'],
                                                  !c.wrap && 'whitespace-nowrap',
                                                  c.align === 'end' && 'tabular-nums',
                                                  SHOW[c.show ?? 'always'],
                                              )}
                                          >
                                              {c.cell(row)}
                                          </td>
                                      ))}
                                      {rowActions ? (
                                          <td className={cn('border-b border-line text-end group-hover:bg-hover', edge, rowH)}>
                                              <RowActions actions={rowActions(row)} />
                                          </td>
                                      ) : null}
                                  </tr>
                                  </Fragment>
                              );
                          })}
                </tbody>
            </table>
        </div>
    );
}
