import type { ReactNode } from 'react';
import type { AsyncLoader } from '@/components/form/Combobox';
import type { PageMeta } from '@/types/core';

export interface FilterOption {
    value: string;
    label: string;
}

interface FilterBase {
    /** Unique id of the filter (also its Spatie key for single-key types). */
    key: string;
    label: string;
}

/** A filter field. Every type maps onto Spatie `filter[...]` keys that the endpoint allow-lists. */
export type FilterDef =
    | (FilterBase & { type: 'text'; placeholder?: string })
    | (FilterBase & { type: 'select'; options: ReadonlyArray<FilterOption> })
    /** `filter[key]=a,b,c` (Spatie array filter). */
    | (FilterBase & { type: 'multiselect'; options: ReadonlyArray<FilterOption> })
    /** `filter[fromKey]` and `filter[toKey]` (ISO dates). */
    | (FilterBase & { type: 'dateRange'; fromKey: string; toKey: string })
    /** One day: `filter[key]=<ISO date>`. */
    | (FilterBase & { type: 'date' })
    | (FilterBase & { type: 'numberRange'; minKey: string; maxKey: string; step?: number })
    /** `filter[key]=1` when on, removed when off. */
    | (FilterBase & { type: 'boolean'; trueLabel?: string })
    /** Typeahead against the server (student, course, teacher ...). `filter[key]=<uuid>`. */
    | (FilterBase & { type: 'async'; loader: AsyncLoader; placeholder?: string });

export interface ListQuery {
    /** Spatie filter map, values serialised ("a,b" multi, "1" boolean). */
    filters: Record<string, string>;
    /** Spatie sort: `name`, `-created_at`, or null for the endpoint default. */
    sort: string | null;
    page: number;
    perPage: number | null;
    include: string[];
}

export const EMPTY_QUERY: ListQuery = { filters: {}, sort: null, page: 1, perPage: null, include: [] };

/** One active filter (chips, print summary). */
export interface ActiveFilter {
    keys: string[];
    label: string;
    value: string;
}

export interface ListController {
    query: ListQuery;
    loading: boolean;
    setFilters: (filters: Record<string, string>) => void;
    removeKeys: (keys: string[]) => void;
    clearFilters: () => void;
    setSort: (sort: string | null) => void;
    setPage: (page: number) => void;
    setPerPage: (perPage: number) => void;
    /** Replace filters + sort + perPage at once (saved views). */
    apply: (q: Pick<ListQuery, 'filters' | 'sort' | 'perPage'>) => void;
    reload: () => void;
    /** Current query string (no `?`) for export / print endpoints. */
    queryString: string;
    /** Every row of the current filters (at most `max`), read page by page from this same screen, so its query, permission and branch rules apply. */
    fetchAll?: <T>(rows: ReadonlyArray<T>, meta: PageMeta | null, max: number) => Promise<ReadonlyArray<T>>;
}

export interface DataListColumn<T> {
    key: string;
    header: string;
    cell: (row: T) => ReactNode;
    /** Spatie sort name; makes the header clickable. */
    sortKey?: string;
    align?: 'start' | 'end' | 'center';
    /** Allow the cell text to wrap (long text such as notes). Cells are single-line by default; the table scrolls sideways. */
    wrap?: boolean;
    /** Breakpoint at which the column appears in the table (tablet drops `lg`/`xl` ones). */
    show?: 'always' | 'lg' | 'xl';
    defaultHidden?: boolean;
    /** Cannot be hidden in the column chooser. */
    required?: boolean;
    /** Phone card role: `title`, `subtitle`, `badge` (top-end), `meta` (label/value grid, default), `hidden`. */
    card?: 'title' | 'subtitle' | 'badge' | 'meta' | 'hidden';
    /** Money column: the amount that counts in the printed total (0 for a void row). */
    total?: (row: T) => string | number | null | undefined;
    /** Plain-text value for CSV. Defaults to the cell text. Print uses the cell as shown (`data-print` on an element replaces its text). */
    value?: (row: T) => string | number | null | undefined;
    width?: string;
}

export interface RowAction {
    key: string;
    label: string;
    icon?: ReactNode;
    /** Inertia link ... */
    href?: string;
    /** ... or a handler. */
    onClick?: () => void;
    danger?: boolean;
    hidden?: boolean;
    disabled?: boolean;
}
