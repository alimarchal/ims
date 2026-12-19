import { useEffect, useId, useRef, useState } from 'react';
import { router } from '@inertiajs/react';
import { Search } from 'lucide-react';
import { api } from '@/lib/http';
import { useT } from '@/lib/i18n';
import { cn } from '@/lib/cn';
import { useDebounced } from '@/hooks/useDebounced';

export interface SearchItem { id: string; title: string; subtitle: string | null; href: string }
export interface SearchGroup { key: string; label: { en: string; ur: string }; items: SearchItem[] }

/** Fetches `/search?q=` (students, invoices, receipts, certificates the user may open). Reusable by the Ctrl+K palette. */
export async function globalSearch(q: string, signal?: AbortSignal): Promise<SearchGroup[]> {
    const res = await api.get<{ groups: SearchGroup[] }>('/search', { q }, signal);
    return res.groups;
}

/** Inline "find anything" box (dashboard header): same endpoint as the palette, keyboard friendly, results grouped by type. */
export function GlobalSearchBox({ className }: { className?: string }) {
    const { t, pick } = useT();
    const id = useId();
    const [q, setQ] = useState('');
    const [groups, setGroups] = useState<SearchGroup[]>([]);
    const [open, setOpen] = useState(false);
    const [active, setActive] = useState(0);
    const [busy, setBusy] = useState(false);
    const dq = useDebounced(q.trim(), 250);
    const box = useRef<HTMLDivElement>(null);
    const flat = groups.flatMap((g) => g.items);

    useEffect(() => {
        if (dq.length < 2) {
            setGroups([]);
            return;
        }
        const ac = new AbortController();
        setBusy(true);
        globalSearch(dq, ac.signal)
            .then((g) => {
                setGroups(g);
                setActive(0);
                setBusy(false);
            })
            .catch((e: unknown) => {
                if (!(e instanceof DOMException && e.name === 'AbortError')) setBusy(false);
            });
        return () => ac.abort();
    }, [dq]);

    useEffect(() => {
        const off = (e: PointerEvent) => {
            if (box.current && !box.current.contains(e.target as Node)) setOpen(false);
        };
        document.addEventListener('pointerdown', off);
        return () => document.removeEventListener('pointerdown', off);
    }, []);

    const go = (item: SearchItem | undefined) => {
        if (!item) return;
        setOpen(false);
        router.visit(item.href);
    };
    let idx = -1;

    return (
        <div ref={box} className={cn('relative', className)}>
            <Search className="pointer-events-none absolute start-3.5 top-1/2 size-4 -translate-y-1/2 text-ink-3" aria-hidden />
            <input
                type="search"
                role="combobox"
                aria-expanded={open && q.trim().length >= 2}
                aria-controls={`${id}-list`}
                aria-activedescendant={flat[active] ? `${id}-${active}` : undefined}
                value={q}
                onChange={(e) => {
                    setQ(e.target.value);
                    setOpen(true);
                }}
                onFocus={() => setOpen(true)}
                onKeyDown={(e) => {
                    if (e.key === 'ArrowDown') {
                        e.preventDefault();
                        setActive((a) => Math.min(a + 1, flat.length - 1));
                    } else if (e.key === 'ArrowUp') {
                        e.preventDefault();
                        setActive((a) => Math.max(a - 1, 0));
                    } else if (e.key === 'Enter') {
                        e.preventDefault();
                        go(flat[active]);
                    } else if (e.key === 'Escape') setOpen(false);
                }}
                placeholder={t('dashboard.search.placeholder')}
                aria-label={t('dashboard.search.placeholder')}
                enterKeyHint="search"
                data-testid="dashboard-search"
                className="h-11 w-full rounded-[11px] bg-surface ps-10 pe-3 text-[16px] text-ink shadow-[var(--shadow-sm)] outline-none placeholder:text-ink-3 focus:shadow-[0_0_0_1px_var(--accent-solid),var(--ring)] lg:h-10 lg:text-sm"
            />
            {open && dq.length >= 2 ? (
                <ul id={`${id}-list`} role="listbox" aria-label={t('dashboard.search.results')} className="glass anim-pop absolute inset-x-0 top-full z-30 mt-2 max-h-[60dvh] overflow-auto rounded-2xl p-2 shadow-[var(--shadow-lg)]">
                    {groups.length === 0 ? <li className="px-3 py-6 text-center text-[14px] text-ink-3">{busy ? t('common.loading') : t('dashboard.search.none')}</li> : null}
                    {groups.map((g) => (
                        <li key={g.key} role="presentation">
                            <p className="px-3 pt-2 pb-1 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{pick(g.label)}</p>
                            {g.items.map((it) => {
                                idx += 1;
                                const i = idx;
                                return (
                                    <div
                                        key={it.id}
                                        id={`${id}-${i}`}
                                        role="option"
                                        aria-selected={i === active}
                                        onMouseMove={() => setActive(i)}
                                        onClick={() => go(it)}
                                        className={cn('flex min-h-11 cursor-pointer flex-col justify-center rounded-[10px] px-3 py-1.5', i === active ? 'bg-accent-solid text-white' : 'text-ink')}
                                    >
                                        <span className="truncate text-[15px] lg:text-sm">{it.title}</span>
                                        {it.subtitle ? <span className={cn('truncate text-[12px]', i === active ? 'text-white/80' : 'text-ink-3')}>{it.subtitle}</span> : null}
                                    </div>
                                );
                            })}
                        </li>
                    ))}
                </ul>
            ) : null}
        </div>
    );
}
