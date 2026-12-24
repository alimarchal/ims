import { useCallback, useEffect, useMemo, useRef, useState } from 'react';
import { router, usePage } from '@inertiajs/react';
import { api, http, HttpError } from '@/lib/http';
import type { PageMeta } from '@/types/core';
import { buildQueryString, parseQuery } from '@/components/datalist/queryString';
import type { ListController, ListQuery } from '@/components/datalist/types';

interface Defaults {
    sort?: string | null;
    perPage?: number | null;
}

function controller(query: ListQuery, loading: boolean, commit: (next: ListQuery) => void, reload: () => void): ListController {
    return {
        query,
        loading,
        reload,
        queryString: buildQueryString(query),
        setFilters: (filters) => commit({ ...query, filters, page: 1 }),
        removeKeys: (keys) => {
            const filters = { ...query.filters };
            keys.forEach((k) => delete filters[k]);
            commit({ ...query, filters, page: 1 });
        },
        clearFilters: () => commit({ ...query, filters: {}, page: 1 }),
        setSort: (sort) => commit({ ...query, sort, page: 1 }),
        setPage: (page) => commit({ ...query, page }),
        setPerPage: (perPage) => commit({ ...query, perPage, page: 1 }),
        apply: (q) => commit({ ...query, filters: q.filters, sort: q.sort, perPage: q.perPage, page: 1 }),
    };
}

/**
 * List state for an INERTIA page. The URL (`?filter[x]=..&sort=..&page=..`, Spatie QueryBuilder format) is the single source of truth;
 * every change is a partial reload (`only`) that preserves state and scroll. The page reads rows from its own props.
 *
 *   const list = useInertiaList({ only: ['students'], defaults: { sort: '-admitted_on' } });
 */
export function useInertiaList(opts: { only?: string[]; defaults?: Defaults } = {}): ListController {
    const page = usePage();
    const { url } = page;
    const [path, search = ''] = url.split('?');
    const defaults = useRef(opts.defaults);
    const only = useRef(opts.only);
    const query = useMemo(() => parseQuery(search, defaults.current), [search]);
    const [loading, setLoading] = useState(false);

    const commit = useCallback(
        (next: ListQuery) => {
            const qs = buildQueryString(next);
            router.get(`${path}${qs ? `?${qs}` : ''}`, {}, {
                preserveState: true,
                preserveScroll: true,
                replace: true,
                only: only.current,
                onStart: () => setLoading(true),
                onFinish: () => setLoading(false),
            });
        },
        [path],
    );
    const reload = useCallback(() => {
        router.reload({ only: only.current, onStart: () => setLoading(true), onFinish: () => setLoading(false) });
    }, []);
    const fetchAll = useCallback<NonNullable<ListController['fetchAll']>>(
        async <T,>(rows: ReadonlyArray<T>, meta: PageMeta | null, max: number) => {
            type Data = T[] | { data: T[]; meta: PageMeta };
            const props = page.props as unknown as Record<string, Data | undefined>;
            const key = Object.keys(props).find((k) => props[k] === rows || (props[k] as { data?: unknown } | undefined)?.data === rows);
            if (!key || !meta || meta.total <= rows.length) return rows;
            const read = async (n: number) => {
                const res = await http<{ props: Record<string, Data> & { meta?: PageMeta } }>('GET', `${path}?${buildQueryString({ ...query, perPage: 100, page: n })}`, {
                    headers: {
                        'X-Inertia': 'true', 'X-Inertia-Version': page.version ?? '', 'X-Inertia-Partial-Component': page.component,
                        'X-Inertia-Partial-Data': 'meta' in props ? `${key},meta` : key,
                    },
                });
                const v = res.props[key] as Data;
                return Array.isArray(v) ? { data: v, meta: res.props.meta as PageMeta } : v;
            };
            const first = await read(1);
            const all = [...first.data];
            // a few requests at a time: quick, and never a burst that the server would refuse
            for (let n = 2; n <= first.meta.last_page && all.length < max; n += 4) {
                const more = await Promise.all([0, 1, 2, 3].map((i) => n + i).filter((p) => p <= first.meta.last_page).map(read));
                more.forEach((m) => all.push(...m.data));
            }
            return all.slice(0, max);
        },
        [page, path, query],
    );
    return useMemo(() => ({ ...controller(query, loading, commit, reload), fetchAll }), [query, loading, commit, reload, fetchAll]);
}

export interface FetchList<T> extends ListController {
    rows: T[];
    meta: PageMeta | null;
    error: HttpError | null;
}

/**
 * List state for a JSON endpoint (lists inside modals, dashboards, embedded tables). Same URL contract and ListController.
 * `fetcher` replaces the HTTP call (demo data, tests).
 */
export function useFetchList<T>(
    endpoint: string,
    opts: {
        defaults?: Defaults;
        syncUrl?: boolean;
        fetcher?: (queryString: string, signal: AbortSignal) => Promise<{ data: T[]; meta: PageMeta }>;
    } = {},
): FetchList<T> {
    const { syncUrl = false, fetcher } = opts;
    const defaults = useRef(opts.defaults);
    const [query, setQuery] = useState<ListQuery>(() => parseQuery(syncUrl ? window.location.search : '', defaults.current));
    const [rows, setRows] = useState<T[]>([]);
    const [meta, setMeta] = useState<PageMeta | null>(null);
    const [error, setError] = useState<HttpError | null>(null);
    const [loading, setLoading] = useState(true);
    const [tick, setTick] = useState(0);

    const commit = useCallback(
        (next: ListQuery) => {
            setQuery(next);
            if (syncUrl) {
                const qs = buildQueryString(next);
                window.history.replaceState(window.history.state, '', `${window.location.pathname}${qs ? `?${qs}` : ''}`);
            }
        },
        [syncUrl],
    );

    const qs = useMemo(() => buildQueryString(query), [query]);

    useEffect(() => {
        const ac = new AbortController();
        setLoading(true);
        (fetcher ? fetcher(qs, ac.signal) : api.get<{ data: T[]; meta: PageMeta }>(`${endpoint}${qs ? `?${qs}` : ''}`, undefined, ac.signal))
            .then((res) => {
                setRows(res.data);
                setMeta(res.meta);
                setError(null);
                setLoading(false);
            })
            .catch((e: unknown) => {
                if (e instanceof DOMException && e.name === 'AbortError') return;
                setError(e instanceof HttpError ? e : new HttpError(0, e instanceof Error ? e.message : 'Network error'));
                setLoading(false);
            });
        return () => ac.abort();
    }, [endpoint, qs, tick, fetcher]);

    const reload = useCallback(() => setTick((n) => n + 1), []);
    const base = useMemo(() => controller(query, loading, commit, reload), [query, loading, commit, reload]);
    return useMemo(() => ({ ...base, rows, meta, error }), [base, rows, meta, error]);
}
