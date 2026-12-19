import { useCallback, useEffect, useLayoutEffect, useRef, useState } from 'react';
import { createPortal } from 'react-dom';
import { Link, usePage } from '@inertiajs/react';
import { ChevronRight } from 'lucide-react';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { iconFor } from '@/lib/icons';
import { activeItem, GROUP_ICONS, groupOf } from '@/lib/nav';
import { readJson, writeJson } from '@/lib/storage';
import type { NavGroup, NavItem } from '@/types/core';

/*
 * Main navigation (starter kit `NavMain`), grouped into at most 7 collapsible groups that the server already filtered by permission.
 *  - expanded sidebar / phone sheet: group headers with a chevron; open state is remembered (localStorage `ims.nav.open`) and the
 *    group of the current page always opens;
 *  - collapsed (icon) sidebar: one icon per group; it opens a frosted flyout with the group's screens.
 */
const OPEN_KEY = 'ims.nav.open';

function Badge({ value, active, dot }: { value: NavItem['badge']; active?: boolean; dot?: boolean }) {
    if (value === null || value === 0 || value === '') return null;
    return (
        <span
            className={cn(
                'grid place-items-center rounded-full leading-none font-semibold',
                dot ? 'absolute -end-1 -top-1 h-4 min-w-4 px-1 text-[10px]' : 'h-5 min-w-5 px-1.5 text-[11px]',
                active ? 'bg-accent-solid text-white' : 'bg-danger-solid text-white',
            )}
        >
            {value}
        </span>
    );
}

function ItemLink({ item, active, onNavigate }: { item: NavItem; active: boolean; onNavigate?: () => void }) {
    const { pick } = useT();
    const Icon = iconFor(item.icon);
    return (
        <Link
            href={item.href}
            onClick={onNavigate}
            aria-current={active ? 'page' : undefined}
            data-nav-item={item.key}
            className={cn(
                'group/item relative flex h-10 items-center gap-2.5 rounded-[10px] px-2.5 text-[14px] font-medium transition duration-150 outline-none focus-visible:shadow-[var(--ring)] lg:h-9 lg:text-[13.5px]',
                active ? 'bg-accent-soft text-accent' : 'text-ink-2 hover:bg-hover hover:text-ink',
            )}
        >
            {active ? <span className="absolute inset-y-2 start-0 w-[3px] rounded-full bg-accent-solid" aria-hidden /> : null}
            <Icon className={cn('size-[18px] shrink-0', active ? 'text-accent' : 'text-ink-3 group-hover/item:text-ink-2')} aria-hidden />
            <span className="min-w-0 flex-1 truncate">{pick(item.label)}</span>
            <Badge value={item.badge} active={active} />
        </Link>
    );
}

export function NavMain({ nav, collapsed, onNavigate }: { nav: ReadonlyArray<NavGroup>; collapsed?: boolean; onNavigate?: () => void }) {
    const { url } = usePage();
    const { pick, t } = useT();
    const current = activeItem(nav, url);
    const currentGroup = groupOf(nav, current?.key);
    const [open, setOpen] = useState<Record<string, boolean>>(() => readJson<Record<string, boolean>>(OPEN_KEY, {}));

    const isOpen = (key: string) => open[key] ?? (key === currentGroup?.key || key === 'overview');

    // the group of the current page always opens (also after jumping there from the search palette)
    useEffect(() => {
        if (currentGroup && open[currentGroup.key] === false) {
            setOpen((o) => {
                const next = { ...o, [currentGroup.key]: true };
                writeJson(OPEN_KEY, next);
                return next;
            });
        }
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [currentGroup?.key]);

    const toggle = (key: string) =>
        setOpen((o) => {
            const next = { ...o, [key]: !isOpen(key) };
            writeJson(OPEN_KEY, next);
            return next;
        });

    if (collapsed) return <NavRail nav={nav} current={current} currentGroup={currentGroup} />;

    // a single group needs no header chrome
    const single = nav.length === 1;

    return (
        <nav aria-label={t('access.sidebar.navigation')} className="flex flex-col gap-1" data-testid="nav-main">
            {nav.map((g) => {
                const expanded = single || isOpen(g.key);
                const panelId = `nav-group-${g.key}`;
                const hasActive = currentGroup?.key === g.key;
                return (
                    <div key={g.key} data-nav-group={g.key}>
                        {single ? (
                            <p className="px-2.5 pt-1 pb-1 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{pick(g.label)}</p>
                        ) : (
                            <button
                                type="button"
                                onClick={() => toggle(g.key)}
                                aria-expanded={expanded}
                                aria-controls={panelId}
                                className="group/gh flex h-8 w-full items-center gap-1.5 rounded-lg px-2.5 text-start text-[11.5px] font-semibold tracking-wide text-ink-3 uppercase transition outline-none hover:text-ink-2 focus-visible:shadow-[var(--ring)]"
                            >
                                <span className="min-w-0 flex-1 truncate">{pick(g.label)}</span>
                                {!expanded && hasActive ? <span className="size-1.5 rounded-full bg-accent-solid" aria-hidden /> : null}
                                <ChevronRight className={cn('size-3.5 shrink-0 transition-transform duration-200', expanded ? 'rotate-90' : 'rtl:rotate-180')} aria-hidden />
                            </button>
                        )}
                        <div id={panelId} hidden={!expanded} className="pb-1.5">
                            <ul className="flex flex-col gap-0.5">
                                {g.items.map((item) => (
                                    <li key={item.key}>
                                        <ItemLink item={item} active={current?.key === item.key} onNavigate={onNavigate} />
                                    </li>
                                ))}
                            </ul>
                        </div>
                    </div>
                );
            })}
        </nav>
    );
}

/** Collapsed sidebar: one button per group + a flyout list (fixed position so the scroll area never clips it). */
function NavRail({ nav, current, currentGroup }: { nav: ReadonlyArray<NavGroup>; current: NavItem | null; currentGroup: NavGroup | null }) {
    const { pick, t } = useT();
    const [openKey, setOpenKey] = useState<string | null>(null);
    const [pos, setPos] = useState<{ top: number; inset: number } | null>(null);
    const buttons = useRef<Record<string, HTMLButtonElement | null>>({});
    const panel = useRef<HTMLDivElement>(null);

    const close = useCallback((focus = true) => {
        setOpenKey((k) => {
            if (k && focus) buttons.current[k]?.focus();
            return null;
        });
    }, []);

    useLayoutEffect(() => {
        if (!openKey) return;
        const b = buttons.current[openKey]?.getBoundingClientRect();
        if (!b) return;
        const rtl = document.documentElement.dir === 'rtl';
        const height = panel.current?.offsetHeight ?? 0;
        const top = Math.max(8, Math.min(b.top - 6, window.innerHeight - height - 8));
        setPos({ top, inset: rtl ? window.innerWidth - b.left + 10 : b.right + 10 });
    }, [openKey]);

    useEffect(() => {
        if (!openKey) return;
        const onDown = (e: PointerEvent) => {
            const target = e.target as Node;
            if (panel.current?.contains(target) || buttons.current[openKey]?.contains(target)) return;
            close(false);
        };
        const onKey = (e: KeyboardEvent) => {
            if (e.key === 'Escape') close();
        };
        document.addEventListener('pointerdown', onDown);
        document.addEventListener('keydown', onKey);
        panel.current?.querySelector<HTMLElement>('a')?.focus();
        return () => {
            document.removeEventListener('pointerdown', onDown);
            document.removeEventListener('keydown', onKey);
        };
    }, [openKey, close]);

    const group = nav.find((g) => g.key === openKey) ?? null;

    return (
        <nav aria-label={t('access.sidebar.navigation')} data-testid="nav-main">
            <ul className="flex flex-col items-center gap-1">
                {nav.map((g) => {
                    const Icon = iconFor(GROUP_ICONS[g.key] ?? g.items[0]?.icon);
                    const active = currentGroup?.key === g.key;
                    const label = pick(g.label);
                    const badge = g.items.find((i) => i.badge)?.badge ?? null;
                    return (
                        <li key={g.key}>
                            <button
                                ref={(el) => {
                                    buttons.current[g.key] = el;
                                }}
                                type="button"
                                title={label}
                                aria-label={label}
                                aria-haspopup="menu"
                                aria-expanded={openKey === g.key}
                                data-nav-group={g.key}
                                onClick={() => setOpenKey((k) => (k === g.key ? null : g.key))}
                                className={cn(
                                    'relative grid size-10 place-items-center rounded-[11px] transition outline-none focus-visible:shadow-[var(--ring)]',
                                    active ? 'bg-accent-soft text-accent' : 'text-ink-3 hover:bg-hover hover:text-ink',
                                    openKey === g.key && !active && 'bg-active text-ink',
                                )}
                            >
                                <Icon className="size-[19px]" aria-hidden />
                                <Badge value={badge} dot />
                            </button>
                        </li>
                    );
                })}
            </ul>
            {group
                ? createPortal(
                      <div
                          ref={panel}
                          role="menu"
                          aria-label={pick(group.label)}
                          className="glass anim-pop fixed z-[60] w-60 rounded-[14px] p-1.5 shadow-[var(--shadow-lg)]"
                          style={{ top: pos?.top ?? -9999, insetInlineStart: pos?.inset ?? 0 }}
                          data-testid="nav-flyout"
                      >
                          <p className="px-2.5 pt-1.5 pb-1 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{pick(group.label)}</p>
                          <ul className="flex flex-col gap-0.5">
                              {group.items.map((item) => (
                                  <li key={item.key} role="none">
                                      <ItemLink item={item} active={current?.key === item.key} onNavigate={() => close(false)} />
                                  </li>
                              ))}
                          </ul>
                      </div>,
                      document.body,
                  )
                : null}
        </nav>
    );
}
