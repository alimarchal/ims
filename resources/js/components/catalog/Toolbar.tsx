import { useEffect, useId, useMemo, useRef, useState, type ReactNode } from 'react';
import { ListFilter, Search, X } from 'lucide-react';
import { Button, Card, Modal } from '@/components/ui';
import { describeFilters, type FilterDef } from '@/components/datalist';
import { FilterFields, type Draft, type LabelMap } from '@/components/datalist/FilterFields';
import { useViewport } from '@/hooks/useMediaQuery';
import { t } from '@/lib/i18n';

interface Props {
    id: string;
    filters: ReadonlyArray<FilterDef>;
    /** Applied values, `{ key: "serialised" }`, same as `filter[key]` in the URL. */
    value: Record<string, string>;
    onChange: (next: Record<string, string>) => void;
    /** Key of the always-visible search box. */
    searchKey?: string;
    searchPlaceholder?: string;
    /** Controls at the end of the row (date, quick choice ...). */
    children?: ReactNode;
}

/** DataList's toolbar row, panel and chips for pages that show cards or a printed sheet instead of a table. Fields are the shared FilterFields. */
export function Toolbar({ id, filters, value, onChange, searchKey, searchPlaceholder, children }: Props) {
    const phone = useViewport() === 'phone';
    const panelId = useId();
    const [open, setOpen] = useState(false);
    const [draft, setDraft] = useState<Draft>(value);
    const [labels, setLabels] = useState<LabelMap>({});
    const [q, setQ] = useState(searchKey ? (value[searchKey] ?? '') : '');
    const applied = useRef(q);
    const defs = useMemo(() => filters.filter((f) => f.key !== searchKey), [filters, searchKey]);
    const active = describeFilters({ filters: value, sort: null, page: 1, perPage: null, include: [] }, filters, (k) => labels[k]?.label, t('common.yes'));
    const count = active.filter((a) => a.keys[0] !== searchKey).length;

    const serialised = JSON.stringify(value);
    useEffect(() => {
        setDraft(value);
        const external = searchKey ? (value[searchKey] ?? '') : '';
        if (external !== applied.current) {
            applied.current = external;
            setQ(external);
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [serialised, searchKey]);
    useEffect(() => {
        if (!searchKey || q.trim() === applied.current) return;
        const timer = window.setTimeout(() => {
            applied.current = q.trim();
            const next = { ...value };
            if (applied.current === '') delete next[searchKey];
            else next[searchKey] = applied.current;
            onChange(next);
        }, 300);
        return () => window.clearTimeout(timer);
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [q]);

    const remove = (keys: string[]) => onChange(Object.fromEntries(Object.entries(value).filter(([k]) => !keys.includes(k))));
    const clear = () => { setDraft({}); setLabels({}); setOpen(false); onChange({}); };
    const apply = () => {
        const next = { ...draft };
        if (searchKey) {
            delete next[searchKey];
            if (value[searchKey]) next[searchKey] = value[searchKey];
        }
        setOpen(false);
        onChange(next);
    };

    const form = (
        <FilterFields defs={defs} draft={draft} onChange={setDraft} labels={labels} idPrefix={`${id}-f`}
            onLabel={(key, option) => setLabels((l) => { const n = { ...l }; if (option) n[key] = option; else delete n[key]; return n; })} />
    );
    const buttons = (
        <>
            <Button variant="ghost" className="max-sm:flex-1" onClick={clear} disabled={Object.keys(draft).length === 0 && count === 0}>{t('filters.clear')}</Button>
            <Button variant="primary" className="min-w-28 max-sm:flex-1" onClick={apply} data-testid="filters-apply">{t('filters.apply')}</Button>
        </>
    );

    return (
        <Card flush className="no-print mb-5 flex flex-col gap-3 px-4 py-4 sm:px-6">
            <div className="flex flex-wrap items-center gap-2">
                {searchKey ? (
                    <div className="relative min-w-0 flex-1 basis-52 lg:max-w-md">
                        <Search className="pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
                        <input type="search" value={q} onChange={(e) => setQ(e.target.value)} placeholder={searchPlaceholder ?? t('list.search')} aria-label={searchPlaceholder ?? t('list.search')} enterKeyHint="search" data-testid="list-search"
                            className="h-11 w-full rounded-[11px] bg-active ps-10 pe-9 text-[16px] text-ink outline-none placeholder:text-ink-3 focus:bg-surface focus:shadow-[0_0_0_1px_var(--accent-solid),var(--ring)] lg:h-9 lg:text-sm" />
                        {q ? (
                            <button type="button" onClick={() => setQ('')} aria-label={t('common.clear')} className="absolute end-2 top-1/2 grid size-6 -translate-y-1/2 place-items-center rounded-full bg-ink-3/30 text-surface">
                                <X className="size-3" strokeWidth={3} aria-hidden />
                            </button>
                        ) : null}
                    </div>
                ) : null}
                {defs.length > 0 ? (
                    <Button onClick={() => setOpen((o) => !o)} aria-expanded={open} aria-controls={phone ? undefined : panelId} icon={<ListFilter className="size-4" aria-hidden />}
                        variant={count > 0 ? 'tinted' : 'secondary'} data-testid="filters-toggle">
                        {t('filters.button')}
                        {count > 0 ? <span className="grid h-5 min-w-5 place-items-center rounded-full bg-accent-solid px-1.5 text-[11px] leading-none font-semibold text-white" data-testid="filters-count">{count}</span> : null}
                    </Button>
                ) : null}
                {children ? <div className="ms-auto flex flex-wrap items-center gap-2 max-sm:w-full">{children}</div> : null}
            </div>

            {defs.length > 0 && !phone && open ? (
                <section id={panelId} aria-label={t('filters.panel')} className="anim-pop rounded-2xl bg-surface-2 p-4 sm:p-5" data-testid="filters-panel">
                    {form}
                    <div className="mt-5 flex flex-wrap items-center justify-between gap-2 border-t border-line pt-4">{buttons}</div>
                </section>
            ) : null}
            {phone && defs.length > 0 ? <Modal open={open} onClose={() => setOpen(false)} placement="bottom" title={t('filters.button')} footer={buttons}>{form}</Modal> : null}

            {active.length > 0 ? (
                <div className="flex flex-wrap items-center gap-2" role="group" aria-label={t('filters.active')} data-testid="chips">
                    {active.map((a) => (
                        <span key={a.keys.join('|')} className="inline-flex h-8 max-w-full items-center gap-1 rounded-full bg-accent-soft ps-3 pe-1 text-[13px] font-medium text-accent">
                            <span className="truncate"><span className="opacity-75">{a.label}:</span> {a.value}</span>
                            <button type="button" onClick={() => remove(a.keys)} aria-label={t('filters.remove', { name: a.label })} className="grid size-6 shrink-0 place-items-center rounded-full hover:bg-accent/15"><X className="size-3.5" aria-hidden /></button>
                        </span>
                    ))}
                    <button type="button" onClick={clear} className="h-8 rounded-full px-2.5 text-[13px] font-semibold text-ink-2 hover:bg-hover">{t('filters.clearAll')}</button>
                </div>
            ) : null}
        </Card>
    );
}
