import { useMemo, useRef, useState, type KeyboardEvent } from 'react';
import { Link, router, usePage } from '@inertiajs/react';
import { ChevronRight, Search, SearchX } from 'lucide-react';
import { Button, Card, EmptyState, Input } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { iconFor } from '@/lib/icons';
import { useT, type MessageKey } from '@/lib/i18n';
import { searchSettings, SETTINGS_SECTIONS, settingsEntries, type SettingsEntry } from '@/lib/settingsIndex';
import type { SharedProps } from '@/types/core';

/** All settings as cards, with a search over pages, sections and single lists. Built from the user's own menu, so nothing forbidden shows. */
export default function SettingsHub() {
    const { t, pick } = useT();
    const { nav } = usePage<SharedProps>().props;
    const [q, setQ] = useState('');
    const [active, setActive] = useState(0);
    const list = useRef<HTMLUListElement>(null);
    const entries = useMemo(() => settingsEntries(nav), [nav]);
    const found = useMemo(() => searchSettings(entries, q), [entries, q]);
    const searching = q.trim() !== '';
    const partsOf = (e: SettingsEntry) => entries.filter((p) => p.parent !== null && p.parent.en === e.label.en);

    const go = (to: number) => {
        const next = Math.max(0, Math.min(to, found.length - 1));
        setActive(next);
        list.current?.children[next]?.scrollIntoView({ block: 'nearest' });
    };
    const onKey = (e: KeyboardEvent<HTMLInputElement>) => {
        if (e.key === 'ArrowDown') go(active + 1);
        else if (e.key === 'ArrowUp') go(active - 1);
        else if (e.key === 'Enter' && found[active]) router.visit(found[active].href);
        else if (e.key === 'Escape' && q !== '') setQ('');
        else return;
        e.preventDefault();
    };

    return (
        <AppLayout title={t('admin.hub.title')} subtitle={t('admin.hub.subtitle')}>
            <div className="flex flex-col gap-7" data-testid="settings-hub">
                <Input
                    label={t('admin.hub.search')} hideLabel type="search" autoFocus autoComplete="off" placeholder={t('admin.hub.searchHint')} fieldClassName="w-full max-w-2xl"
                    leading={<Search className="size-4" aria-hidden />} value={q} onKeyDown={onKey} data-testid="settings-search"
                    role="combobox" aria-expanded={searching && found.length > 0} aria-controls="settings-results" aria-activedescendant={searching && found[active] ? `set-${active}` : undefined}
                    onChange={(e) => {
                        setQ(e.target.value);
                        setActive(0);
                    }}
                />

                {searching ? (
                    <Card flush className="overflow-hidden">
                        <p className="sr-only" role="status">{t('admin.hub.found', { n: found.length })}</p>
                        {found.length === 0 ? (
                            <EmptyState icon={SearchX} title={t('admin.hub.none', { q: q.trim() })} description={t('admin.hub.noneHelp')} action={<Button onClick={() => setQ('')}>{t('admin.hub.showAll')}</Button>} />
                        ) : (
                            <ul ref={list} id="settings-results" role="listbox" aria-label={t('admin.hub.title')} className="divide-y divide-line" data-testid="settings-results">
                                {found.map((e, i) => {
                                    const Icon = iconFor(e.icon);
                                    return (
                                        <li key={e.id} id={`set-${i}`} role="option" aria-selected={i === active}>
                                            <Link href={e.href} tabIndex={-1} onMouseMove={() => setActive(i)} className={cn('flex min-h-14 items-center gap-3.5 px-4 py-2.5 sm:px-5', i === active && 'bg-accent-soft')}>
                                                <span className="grid size-9 shrink-0 place-items-center rounded-[10px] bg-accent-soft text-accent"><Icon className="size-4.5" aria-hidden /></span>
                                                <span className="min-w-0 flex-1">
                                                    <span className="block truncate text-[15px] font-medium text-ink">{pick(e.label)}</span>
                                                    <span className="block truncate text-[13px] text-ink-3">{[e.parent ? pick(e.parent) : t(`admin.hub.${e.section}` as MessageKey), e.help ? pick(e.help) : ''].filter(Boolean).join(' · ')}</span>
                                                </span>
                                                <ChevronRight className="size-4 shrink-0 text-ink-3 rtl:rotate-180" aria-hidden />
                                            </Link>
                                        </li>
                                    );
                                })}
                            </ul>
                        )}
                    </Card>
                ) : (
                    SETTINGS_SECTIONS.map((section) => {
                        const cards = entries.filter((e) => e.section === section && e.parent === null);
                        if (cards.length === 0) return null;
                        return (
                            <section key={section} aria-labelledby={`hub-${section}`}>
                                <h2 id={`hub-${section}`} className="px-1 text-[17px] font-semibold tracking-tight text-ink">{t(`admin.hub.${section}` as MessageKey)}</h2>
                                <p className="mt-0.5 mb-3 px-1 text-[13px] text-ink-3">{t(`admin.hub.${section}Help` as MessageKey)}</p>
                                <div className="grid gap-3 sm:grid-cols-2 xl:grid-cols-3 2xl:grid-cols-4">
                                    {cards.map((e) => <HubCard key={e.id} entry={e} parts={partsOf(e)} />)}
                                </div>
                            </section>
                        );
                    })
                )}
            </div>
        </AppLayout>
    );
}

function HubCard({ entry, parts }: { entry: SettingsEntry; parts: SettingsEntry[] }) {
    const { t, pick } = useT();
    const Icon = iconFor(entry.icon);
    return (
        <Card flush className="relative flex min-w-0 gap-3.5 p-4 transition focus-within:bg-hover hover:bg-hover">
            <span className="grid size-10 shrink-0 place-items-center rounded-[11px] bg-accent-soft text-accent"><Icon className="size-5" aria-hidden /></span>
            <div className="min-w-0 flex-1">
                {/* the whole card is the link; the small links below sit above it */}
                <Link href={entry.href} className="text-[15px] font-semibold text-ink outline-none after:absolute after:inset-0 after:rounded-[inherit] focus-visible:after:ring-2 focus-visible:after:ring-accent">{pick(entry.label)}</Link>
                {entry.help ? <p className="mt-0.5 text-[13px] text-ink-3">{pick(entry.help)}</p> : null}
                {parts.length > 0 ? (
                    <p className="relative mt-2 flex flex-wrap gap-x-3 gap-y-1 text-[13px]">
                        {parts.slice(0, 4).map((p) => <Link key={p.id} href={p.href} className="text-accent hover:underline max-sm:py-1.5">{pick(p.label)}</Link>)}
                        {parts.length > 4 ? <Link href={entry.href} className="text-ink-3 hover:underline max-sm:py-1.5">{t('admin.hub.moreParts', { n: parts.length - 4 })}</Link> : null}
                    </p>
                ) : null}
            </div>
        </Card>
    );
}
