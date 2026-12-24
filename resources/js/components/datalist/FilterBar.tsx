import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react';
import { ListFilter, Search, X } from 'lucide-react';
import { Button, Modal, SegmentedControl } from '@/components/ui';
import type { ComboOption } from '@/components/form/Combobox';
import { useViewport } from '@/hooks/useMediaQuery';
import { t } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import { FilterFields, type Draft, type LabelMap } from '@/components/datalist/FilterFields';
import { useLabelCache } from '@/components/datalist/prefs';
import { describeFilters } from '@/components/datalist/queryString';
import { EMPTY_QUERY, type FilterDef } from '@/components/datalist/types';

export interface FilterBarProps {
    /** Stable id: namespaces input ids and remembered async labels. */
    id: string;
    /** Applied filters as a flat `{ key: "serialised" }` map (the URL is the usual source). */
    values: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    filters?: ReadonlyArray<FilterDef>;
    searchKey?: string;
    searchPlaceholder?: string;
    /**
     * Key of a `select` or `multiselect` filter offered as a segmented control in the toolbar. A `select` leaves the panel;
     * a `multiselect` stays in it (for picking several) and gets a chip only when several are chosen.
     */
    quickKey?: string;
    /** Buttons at the end of the toolbar row. */
    tools?: ReactNode;
    cache?: ReturnType<typeof useLabelCache>;
}

/**
 * The one filter toolbar: search, quick segmented choice, "Filters" with a count, tools at the end; a panel (bottom sheet
 * on phones) with Reset / Apply; removable chips with "Clear all". DataList uses it; card grids and reports can too.
 */
export function FilterBar({ id, values, onChange, filters = [], searchKey, searchPlaceholder, quickKey, tools, cache }: FilterBarProps) {
    const panelId = useId();
    const phone = useViewport() === 'phone';
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<Draft>(values);
    const [labels, setLabels] = useState<LabelMap>({});
    const own = useLabelCache(id);
    const labelCache = cache ?? own;

    const found = filters.find((f) => f.key === quickKey);
    const quick = found?.type === 'select' || found?.type === 'multiselect' ? found : undefined;
    const defs = useMemo(() => filters.filter((f) => f.key !== searchKey && !(f.key === quick?.key && f.type === 'select')), [filters, searchKey, quick]);
    const active = describeFilters({ ...EMPTY_QUERY, filters: values }, searchKey && !filters.some((f) => f.key === searchKey) ? [{ key: searchKey, label: t('billing.search'), type: 'text' }, ...filters] : filters, labelCache.get, t('common.yes'));
    // a single quick choice is visible in the toolbar already, so it gets no chip
    const shownInToolbar = quick !== undefined && quick.options.some((o) => o.value === values[quick.key]);
    const chips = active.filter((a) => !(shownInToolbar && a.keys[0] === quick?.key));
    const panelActive = chips.filter((a) => !(searchKey && a.keys.length === 1 && a.keys[0] === searchKey));

    const signature = JSON.stringify(values);
    useEffect(() => setDraft(values), [signature]); // eslint-disable-line react-hooks/exhaustive-deps

    const without = (keys: string[]) => Object.fromEntries(Object.entries(values).filter(([k]) => !keys.includes(k)));
    const keep = (key?: string): Record<string, string> => (key && values[key] ? { [key]: values[key] } : {});

    const apply = () => {
        for (const def of defs) {
            if (def.type === 'async' && draft[def.key] && labels[def.key]) labelCache.put(def.key, draft[def.key] ?? '', labels[def.key]?.label ?? '');
        }
        onChange({ ...draft, ...keep(searchKey), ...(quick?.type === 'select' ? keep(quick.key) : {}) });
        setOpen(false);
    };
    const onLabel = (defKey: string, option: ComboOption | null) =>
        setLabels((l) => {
            const next = { ...l };
            if (option) next[defKey] = option;
            else delete next[defKey];
            return next;
        });

    // quick search (debounced 350 ms)
    const [q, setQ] = useState(searchKey ? (values[searchKey] ?? '') : '');
    const lastApplied = useRef(q);
    useEffect(() => {
        if (!searchKey) return;
        const external = values[searchKey] ?? '';
        if (external !== lastApplied.current) {
            lastApplied.current = external;
            setQ(external);
        }
    }, [signature, searchKey]); // eslint-disable-line react-hooks/exhaustive-deps
    useEffect(() => {
        if (!searchKey || q === lastApplied.current) return;
        const timer = window.setTimeout(() => {
            lastApplied.current = q;
            onChange(q.trim() === '' ? without([searchKey]) : { ...values, [searchKey]: q.trim() });
        }, 350);
        return () => window.clearTimeout(timer);
    }, [q]); // eslint-disable-line react-hooks/exhaustive-deps

    const form = <FilterFields defs={defs} draft={draft} onChange={setDraft} labels={labels} onLabel={onLabel} idPrefix={`${id}-f`} />;
    const buttons = (
        <div className="flex w-full items-center justify-between gap-2">
            <Button
                variant="ghost"
                className="max-sm:flex-1"
                disabled={Object.keys(draft).length === 0 && panelActive.length === 0}
                onClick={() => {
                    setDraft({});
                    setLabels({});
                    onChange({});
                    setOpen(false);
                }}
            >
                {t('filters.clear')}
            </Button>
            <Button variant="primary" className="min-w-28 max-sm:flex-1" onClick={apply} data-testid="filters-apply">
                {t('filters.apply')}
            </Button>
        </div>
    );

    return (
        <div className="flex flex-col gap-3">
            <div className="flex flex-wrap items-center gap-2">
                {searchKey ? (
                    <div className="relative min-w-40 flex-1 lg:max-w-md">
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
                ) : null}
                {quick ? (
                    <div className={cn('order-last w-full overflow-x-auto', quick.options.length <= 4 && 'xl:order-none xl:w-auto')} data-testid="quick-filter">
                        <SegmentedControl
                            label={quick.label}
                            value={values[quick.key] ?? ''}
                            onChange={(value) => onChange(value === '' ? without([quick.key]) : { ...values, [quick.key]: value })}
                            options={[{ value: '', label: t('filters.all') }, ...quick.options]}
                            className={cn('min-w-full [&>button]:h-10 lg:[&>button]:h-8', quick.options.length <= 4 ? 'xl:min-w-0' : 'lg:min-w-0')}
                        />
                    </div>
                ) : null}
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
                <div className="ms-auto flex shrink-0 items-center gap-2 empty:hidden">{tools}</div>
            </div>

            {defs.length > 0 && !phone && open ? (
                <section id={panelId} aria-label={t('filters.panel')} className="anim-pop rounded-2xl bg-surface-2 p-4 sm:p-5" data-testid="filters-panel">
                    {form}
                    <div className="mt-5 flex border-t border-line pt-4">{buttons}</div>
                </section>
            ) : null}

            {chips.length > 0 ? (
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('filters.active')} data-testid="chips">
                    {chips.map((a) => (
                        <span key={a.keys.join('|')} className="inline-flex h-8 max-w-full items-center gap-1 rounded-full bg-accent-soft ps-3 pe-1 text-[13px] font-medium text-accent">
                            <span className="truncate">
                                <span className="opacity-75">{a.label}:</span> {a.value}
                            </span>
                            <button type="button" onClick={() => onChange(without(a.keys))} aria-label={t('filters.remove', { name: a.label })} className="grid size-6 shrink-0 place-items-center rounded-full hover:bg-accent/15">
                                <X className="size-3.5" aria-hidden />
                            </button>
                        </span>
                    ))}
                    <button type="button" onClick={() => onChange({})} className="h-8 rounded-full px-2.5 text-[13px] font-semibold text-ink-2 hover:bg-hover">
                        {t('filters.clearAll')}
                    </button>
                </div>
            ) : null}

            {phone && defs.length > 0 ? (
                <Modal open={open} onClose={() => setOpen(false)} placement="bottom" title={t('filters.button')} footer={buttons}>
                    {form}
                </Modal>
            ) : null}
        </div>
    );
}
