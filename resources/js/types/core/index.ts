/** Shared Inertia props published by HandleInertiaRequests (contract with the backend). Keep in sync with docs/ui/foundation.md. */

export type Locale = 'en' | 'ur';

/** A label in both UI languages (server-provided nav, lookups). */
export interface I18nLabel {
    en: string;
    ur: string;
}

export interface AuthUser {
    uuid: string;
    name: string;
    email: string;
    locale: Locale;
    is_platform: boolean;
}

export interface Auth {
    user: AuthUser | null;
    permissions: string[];
    /** The password must be changed (or two-factor set up) before anything else opens. */
    blocked?: boolean;
    roles: string[];
}

export interface Company {
    name: string;
    short_name: string;
    logo_url: string | null;
    address?: string | null;
    phone?: string | null;
}

export interface BranchRef {
    id: string;
    name: string;
    code: string;
    /** Only on the current branch (printed letterhead). */
    address?: string | null;
    phone?: string | null;
}

export interface BranchState {
    /** null = "All branches" (only when can_view_all). */
    current: BranchRef | null;
    accessible: BranchRef[];
    can_view_all: boolean;
}

export interface NavItem {
    key: string;
    label: I18nLabel;
    href: string;
    /** lucide icon key, see lib/icons.ts */
    icon: string;
    permission: string | null;
    badge: number | string | null;
}

export interface NavGroup {
    key: string;
    label: I18nLabel;
    items: NavItem[];
}

export interface RuleFlash {
    reason: string;
    message: string;
}

export interface Flash {
    success: string | null;
    error: string | null;
    warning?: string | null;
    info?: string | null;
    rule: RuleFlash | null;
}

export interface AppInfo {
    name: string;
    version: string;
    offline: boolean;
}

export interface SharedProps {
    auth: Auth;
    company: Company | null;
    branch: BranchState;
    nav: NavGroup[];
    flash: Flash;
    locale: Locale;
    csp_nonce: string | null;
    app: AppInfo;
    /** Laravel validation errors (Inertia). */
    errors: Record<string, string>;
    [key: string]: unknown;
}

/** Laravel LengthAwarePaginator meta (Spatie QueryBuilder lists). */
export interface PageMeta {
    current_page: number;
    last_page: number;
    per_page: number;
    total: number;
    from: number | null;
    to: number | null;
}

/** `{ data, meta }` as produced by a paginated API resource collection. */
export interface Paginated<T> {
    data: T[];
    meta: PageMeta;
}
