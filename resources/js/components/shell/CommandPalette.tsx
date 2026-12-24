import { useEffect, useMemo, useRef, useState, type ReactNode } from 'react';
import { createPortal } from 'react-dom';
import { router } from '@inertiajs/react';
import { CircleHelp, CornerDownLeft, FileText, Languages, Moon, Search, Sun } from 'lucide-react';
import { globalSearch, type SearchGroup } from '@/components/dashboard/GlobalSearchBox';
import { useDebounced } from '@/hooks/useDebounced';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { openHelp } from '@/components/shell/Help';
import { iconFor } from '@/lib/icons';
import { allItems } from '@/lib/nav';
import { useTheme } from '@/lib/theme';
import { normalizeSearch, searchTerms, settingsEntries } from '@/lib/settingsIndex';
import type { NavGroup } from '@/types/core';

export interface Command {
    id: string;
    label: string;
    group: string;
    icon?: ReactNode;
    keywords?: string;
    /** Only listed once the user types (keeps the opening list short). */
    searchOnly?: boolean;
    run: () => void;
}

/* Modules can add commands at runtime (e.g. "Find student"): registerCommands('students', [...]) */
const registry = new Map<string, Command[]>();
export function registerCommands(owner: string, commands: Command[]): () => void {
    registry.set(owner, commands);
    return () => registry.delete(owner);
}

/** Spotlight-style palette (Ctrl/Cmd+K or "/"): jump to any screen, switch theme/language. Arrow keys + Enter. */
export function CommandPalette({ open, onClose, nav }: { open: boolean; onClose: () => void; nav: ReadonlyArray<NavGroup> }) {
    const { t, pick, locale, setLocale } = useT();
    const theme = useTheme();
    const [q, setQ] = useState('');
    const [active, setActive] = useState(0);
    const input = useRef<HTMLInputElement>(null);
    const list = useRef<HTMLUListElement>(null);
    // server search (students, invoices, receipts, certificates the user may open): debounced, stale answers are aborted
    const dq = useDebounced(q.trim(), 250);
    const [found, setFound] = useState<SearchGroup[]>([]);
    const [loading, setLoading] = useState(false);
    useEffect(() => {
        if (!open || dq.length < 2) {
            setFound([]);
            setLoading(false);
            return;
        }
        const ac = new AbortController();
        setLoading(true);
        globalSearch(dq, ac.signal)
            .then((groups) => setFound(groups))
            .catch(() => {
                if (!ac.signal.aborted) setFound([]);
            })
            .finally(() => {
                if (!ac.signal.aborted) setLoading(false);
            });
        return () => ac.abort();
    }, [dq, open]);

    const commands = useMemo<Command[]>(() => {
        const settings = settingsEntries(nav);
        const words = new Map(settings.map((e) => [e.id, e.text]));
        const navCmds: Command[] = nav.flatMap((g) =>
            g.items.map((i) => {
                const Icon = iconFor(i.icon);
                return { id: `nav:${i.key}`, label: pick(i.label), group: pick(g.label), keywords: `${i.label.en} ${i.label.ur} ${i.href} ${words.get(i.key) ?? ''}`, icon: <Icon className="size-4" aria-hidden />, run: () => router.visit(i.href) };
            }),
        );
        // parts of settings pages (one form list, one section) and the personal settings
        const shown = new Set(allItems(nav).map((i) => i.key));
        const settingCmds = settings.filter((e) => !shown.has(e.id)).map<Command>((e) => {
            const Icon = iconFor(e.icon);
            return {
                id: `set:${e.id}`, label: e.parent ? `${pick(e.parent)} · ${pick(e.label)}` : pick(e.label), group: t(e.section === 'personal' ? 'admin.hub.personal' : 'admin.hub.title'),
                keywords: e.text, searchOnly: true, icon: <Icon className="size-4" aria-hidden />, run: () => router.visit(e.href),
            };
        });
        const actions: Command[] = [
            {
                id: 'theme',
                label: theme.resolved === 'dark' ? t('theme.light') : t('theme.dark'),
                group: t('palette.actions'),
                keywords: 'theme dark light mode',
                icon: theme.resolved === 'dark' ? <Sun className="size-4" aria-hidden /> : <Moon className="size-4" aria-hidden />,
                run: theme.toggle,
            },
            { id: 'help', label: t('help.open'), group: t('palette.actions'), keywords: 'help guide manual madad مدد گائیڈ', icon: <CircleHelp className="size-4" aria-hidden />, run: () => openHelp() },
            { id: 'lang', label: locale === 'ur' ? 'English' : 'اردو', group: t('palette.actions'), keywords: 'language urdu english زبان', icon: <Languages className="size-4" aria-hidden />, run: () => setLocale(locale === 'ur' ? 'en' : 'ur') },
        ];
        return [...navCmds, ...settingCmds, ...[...registry.values()].flat(), ...actions];
    }, [nav, pick, t, theme, locale, setLocale]);

    const results = useMemo(() => {
        const terms = searchTerms(q);
        if (terms.length === 0) return commands.filter((c) => !c.searchOnly);
        const local = commands.filter((c) => {
            const text = normalizeSearch(`${c.label} ${c.group} ${c.keywords ?? ''}`);
            return terms.every((w) => text.includes(w));
        });
        const remote = found.flatMap((g) =>
            g.items.map<Command>((item) => ({
                id: `srv:${g.key}:${item.id}`,
                label: item.subtitle ? `${item.title} · ${item.subtitle}` : item.title,
                group: pick(g.label),
                icon: <FileText className="size-4" aria-hidden />,
                run: () => router.visit(item.href),
            })),
        );
        return [...local, ...remote];
    }, [q, commands, found, pick]);

    useEffect(() => {
        if (!open) return;
        setQ('');
        setActive(0);
        const prev = document.activeElement;
        window.setTimeout(() => input.current?.focus(), 0);
        document.documentElement.style.overflow = 'hidden';
        return () => {
            document.documentElement.style.overflow = '';
            if (prev instanceof HTMLElement) prev.focus();
        };
    }, [open]);
    useEffect(() => setActive(0), [q]);
    useEffect(() => {
        list.current?.querySelector(`[data-idx="${active}"]`)?.scrollIntoView({ block: 'nearest' });
    }, [active]);

    if (!open) return null;
    const run = (c: Command | undefined) => {
        if (!c) return;
        onClose();
        c.run();
    };
    let lastGroup = '';

    return createPortal(
        <div className="no-print fixed inset-0 z-[55] flex items-start justify-center p-3 pt-[12dvh] sm:p-6 sm:pt-[14dvh]">
            <div className="glass-scrim anim-fade absolute inset-0" onClick={onClose} aria-hidden />
            <div role="dialog" aria-modal="true" aria-label={t('palette.title')} className="glass anim-dialog relative flex max-h-[70dvh] w-full max-w-xl flex-col overflow-hidden rounded-[20px] shadow-[var(--shadow-lg)]" data-testid="command-palette">
                <div className="flex items-center gap-3 border-b border-line px-4">
                    <Search className="size-5 shrink-0 text-ink-3" aria-hidden />
                    <input
                        ref={input}
                        value={q}
                        onChange={(e) => setQ(e.target.value)}
                        role="combobox"
                        aria-expanded="true"
                        aria-controls="palette-list"
                        aria-activedescendant={results[active] ? `pal-${active}` : undefined}
                        placeholder={t('palette.placeholder')}
                        className="h-14 min-w-0 flex-1 bg-transparent text-[17px] text-ink outline-none placeholder:text-ink-3 focus-visible:shadow-none"
                        onKeyDown={(e) => {
                            if (e.key === 'ArrowDown') {
                                e.preventDefault();
                                setActive((i) => Math.min(i + 1, results.length - 1));
                            } else if (e.key === 'ArrowUp') {
                                e.preventDefault();
                                setActive((i) => Math.max(i - 1, 0));
                            } else if (e.key === 'Enter') {
                                e.preventDefault();
                                run(results[active]);
                            } else if (e.key === 'Escape') {
                                e.preventDefault();
                                onClose();
                            }
                        }}
                    />
                    <kbd className="hidden rounded-md bg-active px-1.5 py-0.5 text-[11px] font-medium text-ink-3 sm:block">Esc</kbd>
                </div>
                <ul ref={list} id="palette-list" role="listbox" aria-label={t('palette.title')} className="overflow-auto overscroll-contain p-2">
                    {results.length === 0 && !loading ? <li className="px-3 py-8 text-center text-[14px] text-ink-3">{t('palette.none')}</li> : null}
                    {results.map((c, i) => {
                        const header = c.group !== lastGroup ? c.group : null;
                        lastGroup = c.group;
                        return (
                            <li key={c.id} role="presentation">
                                {header ? <p className="px-3 pt-2 pb-1 text-[11px] font-semibold tracking-wide text-ink-3 uppercase">{header}</p> : null}
                                <div
                                    id={`pal-${i}`}
                                    data-idx={i}
                                    role="option"
                                    aria-selected={i === active}
                                    onMouseMove={() => setActive(i)}
                                    onClick={() => run(c)}
                                    className={cn('flex h-11 cursor-pointer items-center gap-3 rounded-[10px] px-3 text-[15px]', i === active ? 'bg-accent-solid text-white' : 'text-ink')}
                                >
                                    <span className={cn('shrink-0', i === active ? 'text-white' : 'text-ink-3')}>{c.icon}</span>
                                    <span className="min-w-0 flex-1 truncate">{c.label}</span>
                                    {i === active ? <CornerDownLeft className="size-4 shrink-0 opacity-80 rtl:-scale-x-100" aria-hidden /> : null}
                                </div>
                            </li>
                        );
                    })}
                    {loading ? (
                        <li role="presentation" aria-busy="true" data-testid="palette-loading" className="flex h-11 items-center gap-3 px-3">
                            <span className="size-4 animate-pulse rounded-full bg-active" />
                            <span className="h-3 w-2/3 animate-pulse rounded bg-active" />
                        </li>
                    ) : null}
                </ul>
            </div>
        </div>,
        document.body,
    );
}
