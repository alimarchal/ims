import type { NavGroup, NavItem } from '@/types/core';

/** Nav groups with items the user may see (the server already filters; this only hides, it is not security). */
export function visibleNav(nav: ReadonlyArray<NavGroup>, can: (p: string) => boolean): NavGroup[] {
    return nav
        .map((g) => ({ ...g, items: g.items.filter((i) => !i.permission || can(i.permission)) }))
        .filter((g) => g.items.length > 0);
}

/** Longest href that prefixes the current path wins (so /students/123 highlights Students). */
export function activeItem(nav: ReadonlyArray<NavGroup>, url: string): NavItem | null {
    const path = url.split('?')[0] ?? '';
    let best: NavItem | null = null;
    for (const g of nav) {
        for (const i of g.items) {
            const match = path === i.href || (i.href !== '/' && path.startsWith(`${i.href}/`));
            if (match && (!best || i.href.length > best.href.length)) best = i;
        }
    }
    return best;
}

export function allItems(nav: ReadonlyArray<NavGroup>): NavItem[] {
    return nav.flatMap((g) => g.items);
}

/** Icon key per nav group (collapsed sidebar shows one icon per group). */
export const GROUP_ICONS: Record<string, string> = {
    overview: 'dashboard',
    students: 'students',
    academics: 'academics',
    fees: 'fees',
    accounts: 'accounts',
    messages: 'messages',
    settings: 'settings',
};

export function groupOf(nav: ReadonlyArray<NavGroup>, itemKey: string | undefined): NavGroup | null {
    if (!itemKey) return null;
    return nav.find((g) => g.items.some((i) => i.key === itemKey)) ?? null;
}

/* ---- usage (phone tab bar shows the 4 most used screens) ---- */
const USAGE_KEY = 'ims.nav.usage';
/** Sensible first-day tab bar before there is any history. */
const DEFAULT_TABS = ['dashboard', 'collect', 'students', 'attendance', 'admission', 'invoices', 'marks', 'messages', 'accounting-home', 'users'];

function readUsage(): Record<string, number> {
    try {
        const raw = localStorage.getItem(USAGE_KEY);
        const parsed = raw ? (JSON.parse(raw) as unknown) : {};
        return parsed && typeof parsed === 'object' ? (parsed as Record<string, number>) : {};
    } catch {
        return {};
    }
}

export function recordUsage(itemKey: string): void {
    try {
        const usage = readUsage();
        usage[itemKey] = (usage[itemKey] ?? 0) + 1;
        localStorage.setItem(USAGE_KEY, JSON.stringify(usage));
    } catch {
        /* storage unavailable */
    }
}

/** The `n` most used items the user can see (ties and first use: DEFAULT_TABS, then menu order). */
export function mostUsed(nav: ReadonlyArray<NavGroup>, n = 4): NavItem[] {
    const items = allItems(nav);
    const usage = readUsage();
    const rank = (i: NavItem) => {
        const d = DEFAULT_TABS.indexOf(i.key);
        return d === -1 ? DEFAULT_TABS.length + items.indexOf(i) : d;
    };
    // the defaults start with a head start, so one visit to a rare screen does not push them out
    const score = (i: NavItem) => (usage[i.key] ?? 0) + (DEFAULT_TABS.includes(i.key) ? 5 : 0);
    // pick by usage, show in menu order so the bar does not reshuffle while counts change
    return [...items]
        .sort((a, b) => score(b) - score(a) || rank(a) - rank(b))
        .slice(0, n)
        .sort((a, b) => items.indexOf(a) - items.indexOf(b));
}
