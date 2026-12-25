import { formatDate, isoDate } from '@/lib/format';
import { t } from '@/lib/i18n';
import { EMPTY_QUERY, type ActiveFilter, type FilterDef, type ListQuery } from '@/components/datalist/types';

/** Parse `?filter[a]=b&sort=-c&page=2&per_page=50&include=x,y` into a ListQuery. */
export function parseQuery(search: string, defaults?: Partial<Pick<ListQuery, 'sort' | 'perPage'>>): ListQuery {
    const sp = new URLSearchParams(search.startsWith('?') ? search.slice(1) : search);
    const filters: Record<string, string> = {};
    for (const [k, v] of sp.entries()) {
        const m = /^filter\[([^\]]+)\]$/.exec(k);
        if (m?.[1] && v !== '') filters[m[1]] = v;
    }
    const page = Number.parseInt(sp.get('page') ?? '1', 10);
    const perPage = Number.parseInt(sp.get('per_page') ?? '', 10);
    return {
        ...EMPTY_QUERY,
        filters,
        sort: sp.get('sort') ?? defaults?.sort ?? null,
        page: Number.isFinite(page) && page > 0 ? page : 1,
        perPage: Number.isFinite(perPage) && perPage > 0 ? perPage : (defaults?.perPage ?? null),
        include: (sp.get('include') ?? '').split(',').filter(Boolean),
    };
}

/** Serialise a ListQuery (no leading `?`). Page 1 is omitted to keep URLs short. Spatie format: `filter[x]=`, `sort=`, `page=`. */
export function buildQueryString(q: ListQuery, extra?: Record<string, string>): string {
    const sp = new URLSearchParams();
    for (const [k, v] of Object.entries(q.filters)) if (v !== '') sp.set(`filter[${k}]`, v);
    if (q.sort) sp.set('sort', q.sort);
    if (q.include.length) sp.set('include', q.include.join(','));
    if (q.perPage) sp.set('per_page', String(q.perPage));
    if (q.page > 1) sp.set('page', String(q.page));
    for (const [k, v] of Object.entries(extra ?? {})) sp.set(k, v);
    return sp.toString().replace(/%5B/g, '[').replace(/%5D/g, ']').replace(/%2C/g, ',');
}

/** Keys a filter owns inside `filter[...]`. */
export function keysOf(def: FilterDef): string[] {
    switch (def.type) {
        case 'dateRange':
            return [def.fromKey, def.toKey];
        case 'numberRange':
            return [def.minKey, def.maxKey];
        default:
            return [def.key];
    }
}

export interface DatePreset {
    key: 'today' | 'week' | 'month';
    label: string;
    from: string;
    to: string;
}

/** Quick date ranges offered by every date filter (weeks start on Monday). */
export function datePresets(now: Date = new Date()): DatePreset[] {
    const day = (offset: number) => new Date(now.getFullYear(), now.getMonth(), now.getDate() + offset);
    const monday = -((now.getDay() + 6) % 7);
    return [
        { key: 'today', label: t('filters.today'), from: isoDate(now), to: isoDate(now) },
        { key: 'week', label: t('filters.thisWeek'), from: isoDate(day(monday)), to: isoDate(day(monday + 6)) },
        {
            key: 'month',
            label: t('filters.thisMonth'),
            from: isoDate(new Date(now.getFullYear(), now.getMonth(), 1)),
            to: isoDate(new Date(now.getFullYear(), now.getMonth() + 1, 0)),
        },
    ];
}

/** "This month", "01-Jan-2026 – 31-Jan-2026", "From …". */
function describeDates(from: string, to: string): string {
    const preset = datePresets().find((p) => p.from === from && p.to === to);
    if (preset) return preset.label;
    if (from && to) return from === to ? formatDate(from) : `${formatDate(from)} – ${formatDate(to)}`;
    return from ? `${t('filters.from')} ${formatDate(from)}` : `${t('filters.to')} ${formatDate(to)}`;
}

export type LabelLookup = (defKey: string, value: string) => string | undefined;

/** Human-readable active filters. Unknown keys are shown raw so nothing is silently hidden. */
export function describeFilters(query: ListQuery, defs: ReadonlyArray<FilterDef>, lookup?: LabelLookup, yes = 'Yes'): ActiveFilter[] {
    const out: ActiveFilter[] = [];
    const seen = new Set<string>();
    for (const def of defs) {
        const keys = keysOf(def);
        keys.forEach((k) => seen.add(k));
        const vals = keys.map((k) => query.filters[k] ?? '');
        if (vals.every((v) => v === '')) continue;
        let value: string;
        switch (def.type) {
            case 'select':
                value = def.options.find((o) => o.value === vals[0])?.label ?? vals[0] ?? '';
                break;
            case 'multiselect':
                value = (vals[0] ?? '').split(',').map((v) => def.options.find((o) => o.value === v)?.label ?? v).join(', ');
                break;
            case 'date':
                value = formatDate(vals[0] ?? '');
                break;
            case 'dateRange':
                value = describeDates(vals[0] ?? '', vals[1] ?? '');
                break;
            case 'numberRange':
                value = `${vals[0] || '…'} – ${vals[1] || '…'}`;
                break;
            case 'boolean':
                value = def.trueLabel ?? yes;
                break;
            case 'async':
                value = lookup?.(def.key, vals[0] ?? '') ?? vals[0] ?? '';
                break;
            default:
                value = vals[0] ?? '';
        }
        out.push({ keys, label: def.label, value });
    }
    for (const [k, v] of Object.entries(query.filters)) if (!seen.has(k) && v !== '') out.push({ keys: [k], label: k, value: v });
    return out;
}
