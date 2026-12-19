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
