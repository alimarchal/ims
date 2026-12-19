import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react';
import { router } from '@inertiajs/react';
import { AlertCircle, Download, ListFilter, Rows3, Rows4, Search, SearchX, X } from 'lucide-react';
import { Button, Card, EmptyState, IconButton, MenuItem, Modal, Pagination, Popover } from '@/components/ui';
import { PrintButton } from '@/components/print/PrintButton';
import type { ComboOption } from '@/components/form/Combobox';
import { useViewport } from '@/hooks/useMediaQuery';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import type { PageMeta } from '@/types/core';
import { ColumnChooser } from '@/components/datalist/ColumnChooser';
import { DataCards } from '@/components/datalist/DataCards';
import { DataTable, type Selection } from '@/components/datalist/DataTable';
import { FilterFields, type Draft, type LabelMap } from '@/components/datalist/FilterFields';
import { PrintTable, downloadCsv } from '@/components/datalist/PrintTable';
import { useColumnPrefs, useDensity, useLabelCache } from '@/components/datalist/prefs';
import { describeFilters } from '@/components/datalist/queryString';
import { ViewsMenu } from '@/components/datalist/ViewsMenu';
import { useSavedViews, type SavedViewStore } from '@/components/datalist/views';
import type { DataListColumn, FilterDef, ListController, RowAction } from '@/components/datalist/types';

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
    /** Row navigation (also used by phone cards). */
    rowHref?: (row: T) => string;
    onRowClick?: (row: T) => void;
    /** "..." menu per row. */
    rowActions?: (row: T) => RowAction[];
    /** Enables checkboxes; renders this bar while rows are selected. */
    bulkActions?: (selected: T[], clear: () => void) => ReactNode;
    error?: string | null;
    /** Extra toolbar content (the page's primary action lives in the page header, not here). */
    toolbar?: ReactNode;
    /** Server export (CSV/XLSX/PDF) with the current query string. CSV of loaded rows is always offered. */
    exports?: ReadonlyArray<{ label: string; onClick: (queryString: string) => void }>;
    emptyTitle?: string;
    emptyDescription?: ReactNode;
    emptyAction?: ReactNode;
    viewStore?: SavedViewStore;
    /** Hide toolbar tools (column chooser, views, density, print) for very simple lists. */
    simple?: boolean;
}

/**
 * Server-driven list screen (Spatie QueryBuilder endpoints):
 *  - quick search always visible; every other filter HIDDEN behind "Filters" (count badge), applied filters as removable chips
 *  - desktop table / tablet condensed table / phone cards; skeletons; empty / filtered-empty / error states
 *  - saved views, column chooser, density, row "..." menu, bulk select, CSV + server export hooks, print (A4 / B&W)
 */
export function DataList<T>({
    id, title, list, columns, rows, meta, rowKey, filters = [], searchKey, searchPlaceholder, rowHref, onRowClick, rowActions, bulkActions,
    error, toolbar, exports = [], emptyTitle, emptyDescription, emptyAction, viewStore, simple,
}: DataListProps<T>) {
    const viewport = useViewport();
    const panelId = useId();
    const phone = viewport === 'phone';
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<Draft>(list.query.filters);
    const [labels, setLabels] = useState<LabelMap>({});
    const [density, setDensity] = useDensity();
    const cols = useColumnPrefs(id, columns);
    const cache = useLabelCache(id);
    const savedViews = useSavedViews(id, viewStore);
    const [selected, setSelected] = useState<Set<string>>(new Set());

    const defs = useMemo(() => filters.filter((f) => f.key !== searchKey), [filters, searchKey]);
    const active = useMemo(() => describeFilters(list.query, filters, cache.get, t('common.yes')), [list.query, filters, cache]);
    const panelActive = active.filter((a) => !(searchKey && a.keys.length === 1 && a.keys[0] === searchKey));

    useEffect(() => setDraft(list.query.filters), [list.query.filters]);
    // selection is per page/result set
    useEffect(() => setSelected(new Set()), [list.query]);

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

    const apply = () => {
        for (const def of defs) {
            if (def.type === 'async' && draft[def.key] && labels[def.key]) cache.put(def.key, draft[def.key] ?? '', labels[def.key]?.label ?? '');
        }
        list.setFilters(searchKey && list.query.filters[searchKey] ? { ...draft, [searchKey]: list.query.filters[searchKey] ?? '' } : draft);
        setOpen(false);
    };
    const onLabel = (defKey: string, option: ComboOption | null) =>
        setLabels((l) => {
            const next = { ...l };
            if (option) next[defKey] = option;
            else delete next[defKey];
            return next;
        });

    const activate = rowHref ? (row: T) => router.visit(rowHref(row)) : onRowClick;
    const onSort = (key: string) => list.setSort(list.query.sort === key ? `-${key}` : list.query.sort === `-${key}` ? null : key);

    // quick search (debounced 350 ms)
    const [q, setQ] = useState(searchKey ? (list.query.filters[searchKey] ?? '') : '');
    const lastApplied = useRef(q);
    useEffect(() => {
        if (!searchKey) return;
        const external = list.query.filters[searchKey] ?? '';
        if (external !== lastApplied.current) {
            lastApplied.current = external;
            setQ(external);
        }
    }, [list.query.filters, searchKey]);
    useEffect(() => {
        if (!searchKey || q === lastApplied.current) return;
        const timer = window.setTimeout(() => {
            lastApplied.current = q;
            const next = { ...list.query.filters };
            if (q.trim() === '') delete next[searchKey];
            else next[searchKey] = q.trim();
            list.setFilters(next);
        }, 350);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    const filterForm = (
        <FilterFields defs={defs} draft={draft} onChange={setDraft} labels={labels} onLabel={onLabel} idPrefix={`${id}-f`} />
    );
    const filterButtons = (
        <>
            <Button
                variant="ghost"
                onClick={() => {
                    setDraft({});
                    setLabels({});
                    list.clearFilters();
                    setOpen(false);
                }}
                disabled={Object.keys(draft).length === 0 && panelActive.length === 0}
            >
                {t('filters.clear')}
            </Button>
            <Button variant="primary" onClick={apply} data-testid="filters-apply">
                {t('filters.apply')}
            </Button>
        </>
    );

    const hasData = rows.length > 0;
    const showEmpty = !error && !list.loading && !hasData;
    const selectedRows = rows.filter((r) => selected.has(rowKey(r)));

    return (
        <Card flush className="overflow-hidden">
            <div className="no-print flex flex-col gap-3 px-4 pt-4 pb-3 sm:px-6">
                <div className="flex items-center gap-2">
                    {searchKey ? (
                        <div className="relative min-w-0 flex-1 lg:max-w-md">
                            <Search className="pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                            <input
                                type="search"
                                value={q}
                                onChange={(e) => setQ(e.target.value)}
                                placeholder={searchPlaceholder ?? t('list.search')}
                                aria-label={searchPlaceholder ?? t('list.search')}
                                enterKeyHint="search"
                                data-testid="list-search"
                                className="h-11 w-full rounded-[11px] bg-active ps-10 pe-9 text-[16px] text-ink outline-none placeholder:text-ink-3 focus:bg-surface focus:shadow-[0_0_0_1px_var(--accent-solid),var(--ring)] lg:h-9 lg:text-sm"
                            />
                            {q ? (
                                <button type="button" onClick={() => setQ('')} aria-label={t('common.clear')} className="absolute end-2 top-1/2 grid size-6 -translate-y-1/2 place-items-center rounded-full bg-ink-3/30 text-surface">
                                    <X className="size-3" strokeWidth={3} aria-hidden />
                                </button>
                            ) : null}
                        </div>
                    ) : (
                        <div className="flex-1" />
                    )}
                    <div className="flex shrink-0 items-center gap-2">
                        {defs.length > 0 ? (
                            <Button
                                onClick={() => setOpen((o) => !o)}
                                aria-expanded={open}
                                aria-controls={phone ? undefined : panelId}
                                icon={<ListFilter className="size-4" aria-hidden />}
                                variant={panelActive.length > 0 ? 'tinted' : 'secondary'}
                                data-testid="filters-toggle"
                                aria-label={phone ? t('filters.button') : undefined}
                            >
                                <span className="max-sm:sr-only">{t('filters.button')}</span>
                                {panelActive.length > 0 ? (
                                    <span className="grid h-5 min-w-5 place-items-center rounded-full bg-accent-solid px-1.5 text-[11px] leading-none font-semibold text-white" data-testid="filters-count">
                                        {panelActive.length}
                                    </span>
                                ) : null}
                            </Button>
                        ) : null}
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
                        {!simple ? <PrintButton scoped title={title} iconOnly /> : null}
                        {toolbar}
                    </div>
                </div>

                {defs.length > 0 && !phone && open ? (
                    <section id={panelId} aria-label={t('filters.panel')} className="anim-pop rounded-2xl bg-surface-2 p-4 sm:p-5" data-testid="filters-panel">
                        {filterForm}
                        <div className="mt-4 flex flex-wrap items-center justify-end gap-2">{filterButtons}</div>
                    </section>
                ) : null}

                {active.length > 0 ? (
                    <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('filters.active')} data-testid="chips">
                        {active.map((a) => (
                            <span key={a.keys.join('|')} className="inline-flex h-8 max-w-full items-center gap-1 rounded-full bg-accent-soft ps-3 pe-1 text-[13px] font-medium text-accent">
                                <span className="truncate">
                                    <span className="opacity-75">{a.label}:</span> {a.value}
                                </span>
                                <button
                                    type="button"
                                    onClick={() => {
                                        if (searchKey && a.keys.includes(searchKey)) setQ('');
                                        list.removeKeys(a.keys);
                                    }}
                                    aria-label={t('filters.remove', { name: a.label })}
                                    className="grid size-6 shrink-0 place-items-center rounded-full hover:bg-accent/15"
                                >
                                    <X className="size-3.5" aria-hidden />
                                </button>
                            </span>
                        ))}
                        <button
                            type="button"
                            onClick={() => {
                                setQ('');
                                list.clearFilters();
                            }}
                            className="h-8 rounded-full px-2.5 text-[13px] font-semibold text-ink-2 hover:bg-hover"
                        >
                            {t('filters.clearAll')}
                        </button>
                    </div>
                ) : null}
            </div>

            {phone && defs.length > 0 ? (
                <Modal open={open} onClose={() => setOpen(false)} placement="bottom" title={t('filters.button')} footer={filterButtons}>
                    {filterForm}
                </Modal>
            ) : null}

            {bulkActions && selected.size > 0 ? (
                <div className="no-print anim-pop mx-3 mb-2 flex flex-wrap items-center gap-2 rounded-xl bg-accent-soft px-3 py-2 sm:mx-6" data-testid="bulk-bar">
                    <span className="text-[13px] font-semibold text-accent">{t('list.selected', { n: selected.size })}</span>
                    <div className="flex-1" />
                    {bulkActions(selectedRows, () => setSelected(new Set()))}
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
                ) : showEmpty ? (
                    <EmptyState
                        icon={active.length > 0 ? SearchX : Rows3}
                        title={active.length > 0 ? t('list.emptyFiltered') : (emptyTitle ?? t('list.empty'))}
                        description={active.length > 0 ? t('list.emptyFilteredHint') : emptyDescription}
                        action={active.length > 0 ? <Button onClick={() => { setQ(''); list.clearFilters(); }}>{t('filters.clearAll')}</Button> : emptyAction}
                    />
                ) : phone ? (
                    <DataCards title={title} columns={cols.visible} rows={rows} rowKey={rowKey} rowHref={rowHref} onActivate={activate} rowActions={rowActions} selection={selection} loading={list.loading} />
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
                    />
                )}
            </div>

            {meta && !error && meta.total > 0 ? (
                <div className="border-t border-line">
                    <Pagination meta={meta} onPage={list.setPage} onPerPage={list.setPerPage} disabled={list.loading} />
                </div>
            ) : null}

            <PrintTable title={title} columns={cols.visible} rows={rows} rowKey={rowKey} filters={active} />
            <span className="sr-only" aria-live="polite">
                {list.loading ? t('common.loading') : ''}
            </span>
        </Card>
    );
}
