import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { AlertCircle, Download, Rows3, Rows4, SearchX } from 'lucide-react';
import { Button, Card, EmptyState, IconButton, MenuItem, Pagination, Popover } from '@/components/ui';
import { useViewport } from '@/hooks/useMediaQuery';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import type { PageMeta } from '@/types/core';
import { ColumnChooser } from '@/components/datalist/ColumnChooser';
import { DataCards } from '@/components/datalist/DataCards';
import { DataTable, type Selection } from '@/components/datalist/DataTable';
import { FilterBar } from '@/components/datalist/FilterBar';
import { downloadCsv } from '@/components/datalist/csv';
import { ListPrint } from '@/components/datalist/ListPrint';
import { useColumnPrefs, useDensity, useLabelCache } from '@/components/datalist/prefs';
import { describeFilters } from '@/components/datalist/queryString';
import { ViewsMenu } from '@/components/datalist/ViewsMenu';
import { useSavedViews, type SavedViewStore } from '@/components/datalist/views';
import type { DataListColumn, FilterDef, ListController, RowAction } from '@/components/datalist/types';

/** Every row matching the current filters is selected, not only the loaded page. */
export interface AllMatching {
    total: number;
    filters: Record<string, string>;
}

export interface DataListProps<T> {
    /** Stable id: namespaces saved views, column choice, labels in localStorage. e.g. "students". */
    id: string;
    /** Table caption + printed title. */
    title: string;
    list: ListController;
    columns: ReadonlyArray<DataListColumn<T>>;
    rows: ReadonlyArray<T>;
    meta: PageMeta | null;
    rowKey: (row: T) => string;
    filters?: ReadonlyArray<FilterDef>;
    /** Key of the always-visible quick search (a `text` filter; usually `q`). */
    searchKey?: string;
    searchPlaceholder?: string;
    /** Key of a `select` / `multiselect` filter also offered as a segmented control in the toolbar (see FilterBar). */
    quickKey?: string;
    /** Row navigation (also used by phone cards). */
    rowHref?: (row: T) => string;
    onRowClick?: (row: T) => void;
    /** "..." menu per row. */
    rowActions?: (row: T) => RowAction[];
    /** Enables checkboxes; renders this bar while rows are selected. */
    bulkActions?: (selected: T[], clear: () => void, all: AllMatching | null) => ReactNode;
    /**
     * Opt-in: when the whole page is ticked and more rows match, the bulk bar offers "Select all N matching" up to this many rows.
     * The third `bulkActions` argument then carries the filters: the SERVER must resolve them (only this page is loaded here).
     */
    selectAllLimit?: number;
    error?: string | null;
    /** Extra toolbar content (the page's primary action lives in the page header, not here). */
    toolbar?: ReactNode;
    /** Server export (CSV/XLSX/PDF) with the current query string. CSV of loaded rows is always offered. */
    exports?: ReadonlyArray<{ label: string; onClick: (queryString: string) => void }>;
    emptyTitle?: string;
    emptyDescription?: ReactNode;
    emptyAction?: ReactNode;
    /** The list needs a choice first (an account): say so, also when other filters are set. */
    emptyBecause?: string;
    viewStore?: SavedViewStore;
    /** Heading row above each run of rows with the same key (rows must arrive sorted by it), e.g. one group per day. */
    groupBy?: (row: T) => { key: string; label: ReactNode };
    /** Hide toolbar tools (column chooser, views, density, export) for very simple lists. */
    simple?: boolean;
    /** The page has its own print button for this same table (reports). */
    noPrint?: boolean;
    /** Other columns on paper than on screen (audit log); `wide` = landscape unless the user turns it. */
    printAs?: { columns: ReadonlyArray<DataListColumn<T>>; wide?: boolean };
}

/**
 * Server-driven list screen (Spatie QueryBuilder endpoints):
 *  - quick search always visible; every other filter HIDDEN behind "Filters" (count badge), applied filters as removable chips
 *  - desktop table / tablet condensed table / phone cards; skeletons; empty / filtered-empty / error states
 *  - saved views, column chooser, density, row "..." menu, bulk select, CSV + server export hooks, print of all matching (or the ticked) rows (A4 / 80 mm)
 */
export function DataList<T>({
    id, title, list, columns, rows, meta, rowKey, filters = [], searchKey, searchPlaceholder, quickKey, rowHref, onRowClick, rowActions, bulkActions, selectAllLimit,
    error, toolbar, exports = [], emptyTitle, emptyDescription, emptyAction, emptyBecause, viewStore, groupBy, simple, noPrint, printAs,
}: DataListProps<T>) {
    const viewport = useViewport();
    const phone = viewport === 'phone';
    const [density, setDensity] = useDensity();
    const cols = useColumnPrefs(id, columns);
    const cache = useLabelCache(id);
    const savedViews = useSavedViews(id, viewStore);
    const [selected, pickRows] = useState<Set<string>>(new Set());
    const [allMatching, setAllMatching] = useState(false);
    // any change of single rows ends "all matching"
    const setSelected: typeof pickRows = useCallback((next) => { setAllMatching(false); pickRows(next); }, []);
    const active = useMemo(() => describeFilters(list.query, filters, cache.get, t('common.yes')), [list.query, filters, cache]);

    // selection is per page/result set
    useEffect(() => setSelected(new Set()), [list.query, setSelected]);

    const selection: Selection | undefined = bulkActions
        ? {
              selected,
              toggle: (k) => setSelected((s) => {
                  const n = new Set(s);
                  if (n.has(k)) n.delete(k);
                  else n.add(k);
                  return n;
              }),
              setAll: (keys, on) => setSelected(on ? new Set(keys) : new Set()),
          }
        : undefined;

    const activate = rowHref ? (row: T) => router.visit(rowHref(row)) : onRowClick;
    const onSort = (key: string) => list.setSort(list.query.sort === key ? `-${key}` : list.query.sort === `-${key}` ? null : key);

    const hasData = rows.length > 0;
    const showEmpty = !error && !list.loading && !hasData;
    const selectedRows = rows.filter((r) => selected.has(rowKey(r)));

    const total = meta?.total ?? 0;
    const pageTicked = hasData && selectedRows.length === rows.length;
    const moreMatch = selectAllLimit !== undefined && pageTicked && total > rows.length;
    const all: AllMatching | null = allMatching && moreMatch ? { total, filters: list.query.filters } : null;

    return (
        <Card flush className="overflow-hidden">
            <div className="no-print px-4 pt-4 pb-3 sm:px-6">
                <FilterBar
                    id={id}
                    values={list.query.filters}
                    onChange={list.setFilters}
                    filters={filters}
                    searchKey={searchKey}
                    searchPlaceholder={searchPlaceholder}
                    quickKey={quickKey}
                    cache={cache}
                    tools={
                        <>
                        {!simple && !phone ? (
                            <>
                                <ViewsMenu
                                    views={savedViews.views}
                                    onApply={(v) => list.apply(v.query)}
                                    onSave={(name) => savedViews.save(name, { filters: list.query.filters, sort: list.query.sort, perPage: list.query.perPage })}
                                    onRemove={savedViews.remove}
                                />
                                <ColumnChooser columns={columns} hidden={cols.hidden} onToggle={cols.toggle} onReset={cols.reset} />
                                <IconButton
                                    variant="secondary"
                                    onClick={() => setDensity(density === 'compact' ? 'comfortable' : 'compact')}
                                    aria-pressed={density === 'compact'}
                                    label={t('list.density')}
                                    icon={density === 'compact' ? <Rows4 className="size-4" aria-hidden /> : <Rows3 className="size-4" aria-hidden />}
                                />
                            </>
                        ) : null}
                        {!simple ? (
                            <Popover
                                label={t('list.export')}
                                role="menu"
                                align="end"
                                trigger={(p) => <IconButton {...p} variant="secondary" label={t('list.export')} icon={<Download className="size-4" aria-hidden />} />}
                            >
                                {({ close }) => (
                                    <>
                                        <MenuItem onClick={() => { close(); downloadCsv(id, cols.visible, rows); }}>{t('list.csvPage')}</MenuItem>
                                        {exports.map((e) => (
                                            <MenuItem key={e.label} onClick={() => { close(); e.onClick(list.queryString); }}>{e.label}</MenuItem>
                                        ))}
                                    </>
                                )}
                            </Popover>
                        ) : null}
                        {!noPrint ? <ListPrint title={title} list={list} columns={printAs?.columns ?? cols.visible} wide={printAs?.wide} rows={rows} meta={meta} filters={active} selected={all ? [] : selectedRows} /> : null}
                        {toolbar}
                        </>
                    }
                />
            </div>

            {bulkActions && selected.size > 0 ? (
                <div className="no-print anim-pop mx-3 mb-2 flex flex-wrap items-center gap-2 rounded-xl bg-accent-soft px-3 py-2 sm:mx-6" data-testid="bulk-bar">
                    <span className="text-[13px] font-semibold text-accent">{t('list.selected', { n: all ? all.total : selected.size })}</span>
                    {moreMatch && !all ? (
                        total <= selectAllLimit
                            ? <Button size="sm" variant="ghost" onClick={() => setAllMatching(true)} data-testid="select-all-matching">{t('list.selectAllMatching', { n: total })}</Button>
                            : <span className="text-[12.5px] text-ink-3">{t('list.selectAllTooMany', { n: total, max: selectAllLimit })}</span>
                    ) : null}
                    <div className="flex-1" />
                    {bulkActions(selectedRows, () => setSelected(new Set()), all)}
                    <Button size="sm" variant="ghost" onClick={() => setSelected(new Set())}>
                        {t('common.cancel')}
                    </Button>
                </div>
            ) : null}

            <div className={cn('no-print border-t border-line')} data-testid="list-body" data-viewport={viewport}>
                {error ? (
                    <div role="alert" className="flex flex-col items-center gap-3 px-6 py-14 text-center">
                        <AlertCircle className="size-8 text-danger" aria-hidden />
                        <p className="text-[16px] font-semibold text-ink">{t('list.errorTitle')}</p>
                        <p className="max-w-sm text-[13px] text-ink-3">{error}</p>
                        <Button onClick={list.reload}>{t('common.retry')}</Button>
                    </div>
                ) : showEmpty && emptyBecause ? (
                    <EmptyState icon={Rows3} title={emptyBecause} />
                ) : showEmpty ? (
                    <EmptyState
                        icon={active.length > 0 ? SearchX : Rows3}
                        title={active.length > 0 ? t('list.emptyFiltered') : (emptyTitle ?? t('list.empty'))}
                        description={active.length > 0 ? t('list.emptyFilteredHint') : emptyDescription}
                        action={active.length > 0 ? <Button onClick={list.clearFilters}>{t('filters.clearAll')}</Button> : emptyAction}
                    />
                ) : phone ? (
                    <DataCards title={title} columns={cols.visible} rows={rows} rowKey={rowKey} rowHref={rowHref} onActivate={activate} rowActions={rowActions} selection={selection} loading={list.loading} groupBy={groupBy} />
                ) : (
                    <DataTable
                        title={title}
                        columns={cols.visible}
                        rows={rows}
                        rowKey={rowKey}
                        sort={list.query.sort}
                        onSort={onSort}
                        onActivate={activate}
                        rowActions={rowActions}
                        selection={selection}
                        density={density}
                        loading={list.loading}
                        condensed={viewport === 'tablet'}
                        groupBy={groupBy}
                    />
                )}
            </div>

            {meta && !error && meta.total > 0 ? (
                <div className="border-t border-line">
                    <Pagination meta={meta} onPage={list.setPage} onPerPage={list.setPerPage} disabled={list.loading} />
                </div>
            ) : null}

            <span className="sr-only" aria-live="polite">
                {list.loading ? t('common.loading') : ''}
            </span>
        </Card>
    );
}
