import { Link, usePage } from '@inertiajs/react';
import { Menu } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { iconFor } from '@/lib/icons';
import { activeItem, mostUsed } from '@/lib/nav';
import type { NavGroup } from '@/types/core';

/** Phone tab bar: the user's 4 most used screens (first day: sensible defaults) + "More" (opens the menu sheet). Frosted, safe-area aware. */
export function BottomTabs({ nav, onMore }: { nav: ReadonlyArray<NavGroup>; onMore: () => void }) {
    const { url } = usePage();
    const { pick, t } = useT();
    const items = mostUsed(nav, 4);
    const current = activeItem(nav, url);
    const moreActive = current !== null && !items.some((i) => i.key === current.key);
    const tab = 'relative flex min-w-0 flex-1 flex-col items-center justify-center gap-0.5 pt-1.5 pb-1 text-[10.5px] font-medium transition';
    return (
        <nav aria-label={t('shell.tabs')} className="glass no-print pb-safe fixed inset-x-0 bottom-0 z-30 border-t border-line md:hidden" data-testid="bottom-tabs">
            <ul className="mx-auto flex h-14 rtl:h-[66px] max-w-lg items-stretch">
                {items.map((item) => {
                    const Icon = iconFor(item.icon);
                    const on = current?.key === item.key;
                    return (
                        <li key={item.key} className="flex flex-1">
                            <Link href={item.href} aria-current={on ? 'page' : undefined} className={cn(tab, on ? 'text-accent' : 'text-ink-3')}>
                                <span className="relative">
                                    <Icon className="size-6" strokeWidth={on ? 2.2 : 1.8} aria-hidden />
                                    {item.badge ? <span className="absolute -end-2 -top-1 grid h-4 min-w-4 place-items-center rounded-full bg-danger-solid px-1 text-[10px] leading-none font-semibold text-white">{item.badge}</span> : null}
                                </span>
                                <span className="max-w-full truncate px-1 rtl:pb-1.5">{pick(item.label)}</span>
                            </Link>
                        </li>
                    );
                })}
                <li className="flex flex-1">
                    <button type="button" onClick={onMore} className={cn(tab, moreActive ? 'text-accent' : 'text-ink-3')} data-testid="tab-more">
                        <Menu className="size-6" strokeWidth={1.8} aria-hidden />
                        <span>{t('shell.more')}</span>
                    </button>
                </li>
            </ul>
        </nav>
    );
}
