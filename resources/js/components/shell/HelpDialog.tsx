import { useEffect, useMemo, useRef, useState, type MouseEvent } from 'react';
import { router, usePage } from '@inertiajs/react';
import { ArrowUpRight, BookOpen, ChevronLeft, ChevronRight, List, Search } from 'lucide-react';
import { Button, EmptyState, Input, Modal, SkeletonText } from '@/components/ui';
import { PdfPreview } from '@/components/print';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { usePermission } from '@/lib/permissions';
import { normalizeSearch, searchTerms } from '@/lib/settingsIndex';

interface Topic {
    id: string;
    chapter: string;
    title: string;
    /** Extra search words: the title in the other language, Roman Urdu. */
    words: string;
    /** Its page in the printed manual. */
    page: number;
    href?: string;
    /** Permission of `href`; "a|b" = one of them. */
    can?: string;
    html: string;
}
interface Help {
    /** Screen (Inertia component) to topic. */
    pages: Record<string, string>;
    chapters: Array<{ id: string; title: string }>;
    topics: Topic[];
}

const loaded = new Map<string, Help>();

/** Every word must occur somewhere; hits in the title come first, then hits in the search words. "fees" also finds "fee". */
function search(index: ReadonlyArray<{ topic: Topic; title: string; words: string; text: string }>, query: string): Topic[] {
    const terms = searchTerms(query);
    const rank = (e: (typeof index)[number]) => [e.title, e.words, e.text].findIndex((s) => terms.every((w) => s.includes(w)));
    return index.map((e) => ({ topic: e.topic, rank: rank(e) })).filter((e) => e.rank >= 0).sort((a, b) => a.rank - b.rank).map((e) => e.topic);
}

/** The user guide inside the app: list and search at the start side, the topic beside it (one after the other on phones). */
export default function HelpDialog({ topic: asked, onClose }: { topic?: string; onClose: () => void }) {
    const { t, locale } = useT();
    const { canAny } = usePermission();
    const { component } = usePage();
    const [help, setHelp] = useState<Help | undefined>(loaded.get(locale));
    const [failed, setFailed] = useState(false);
    const [chosen, setChosen] = useState(asked);
    const [query, setQuery] = useState('');
    const [list, setList] = useState(asked !== undefined); // phones: the list instead of the topic (opened from the menu)
    const [zoom, setZoom] = useState<{ src: string; alt: string } | null>(null);
    const [manual, setManual] = useState(false);
    const article = useRef<HTMLDivElement>(null);
    const rows = useRef<HTMLDivElement>(null);

    useEffect(() => setChosen(asked), [asked]);
    useEffect(() => {
        const ac = new AbortController();
        setHelp(loaded.get(locale));
        setFailed(false);
        if (!loaded.has(locale)) {
            fetch(`/help/topics?lang=${locale}`, { signal: ac.signal, headers: { Accept: 'application/json' } })
                .then((r) => (r.ok ? (r.json() as Promise<Help>) : Promise.reject(new Error(String(r.status)))))
                .then((data) => {
                    loaded.set(locale, data);
                    setHelp(data);
                })
                .catch(() => ac.signal.aborted || setFailed(true));
        }
        return () => ac.abort();
    }, [locale]);

    const index = useMemo(
        () => (help?.topics ?? []).map((topic) => ({ topic, title: normalizeSearch(topic.title), words: normalizeSearch(`${topic.title} ${topic.words}`), text: normalizeSearch(`${topic.title} ${topic.words} ${topic.html.replace(/<[^>]+>/g, ' ')}`) })),
        [help],
    );
    const topics = help?.topics ?? [];
    const found = query.trim() ? search(index, query) : null;
    const id = chosen ?? help?.pages[component];
    const at = Math.max(0, topics.findIndex((x) => x.id === id));
    const topic = topics[at];
    const chapter = help?.chapters.find((c) => c.id === topic?.chapter);

    const show = (next: string) => {
        // a chapter without a text of its own opens at its first topic
        setChosen(topics.some((x) => x.id === next) ? next : topics.find((x) => x.chapter === next)?.id);
        setList(false);
    };
    useEffect(() => {
        article.current?.scrollTo(0, 0); // braces: Chrome returns a promise here, React would take it for a cleanup
    }, [topic]);
    useEffect(() => {
        if (query) rows.current?.scrollTo(0, 0); // the best hits are on top
        else document.querySelector('[data-help-current]')?.scrollIntoView({ block: 'nearest' });
    }, [topic, list, query]);

    const onArticleClick = (e: MouseEvent) => {
        const el = e.target as HTMLElement;
        const link = el.closest('a')?.getAttribute('href');
        const picture = el.closest('[data-zoom]')?.querySelector('img');
        if (link?.startsWith('#')) {
            e.preventDefault();
            show(link.slice(1));
        } else if (picture) {
            setZoom({ src: picture.src, alt: picture.alt });
        }
    };

    // Escape reaches every open layer: only the top one closes
    const close = () => {
        if (manual) setManual(false);
        else if (zoom) setZoom(null);
        else onClose();
    };

    const row = (x: Topic) => (
        <li key={x.id}>
            <button
                type="button"
                onClick={() => show(x.id)}
                aria-current={x === topic || undefined}
                data-help-current={x === topic || undefined}
                className={cn('w-full rounded-[10px] px-3 py-2 text-start text-[14px] leading-snug transition', x === topic ? 'bg-accent-soft font-medium text-accent' : 'text-ink-2 hover:bg-hover')}
            >
                {x.title}
            </button>
        </li>
    );

    return (
        <Modal open onClose={close} title={t('help.title')} size="xl" className="help-dialog" data-testid="help-dialog">
            {failed ? (
                <EmptyState title={t('help.failed')} />
            ) : !help || !topic ? (
                <div className="flex-1 p-6"><SkeletonText lines={8} /></div>
            ) : (
                <>
                    <nav aria-label={t('help.topics')} className={cn('flex min-h-0 flex-col border-line md:w-72 md:shrink-0 md:border-e lg:w-80', list ? 'max-md:flex-1' : 'max-md:hidden')}>
                        <div className="px-4 pb-3 pt-1">
                            <Input
                                type="search" autoComplete="off" value={query} onChange={(e) => setQuery(e.target.value)} placeholder={t('help.search')} label={t('help.search')} hideLabel leading={<Search className="size-4" aria-hidden />} data-testid="help-search"
                                onKeyDown={(e) => {
                                    if (e.key === 'Enter' && found?.[0]) show(found[0].id);
                                }}
                            />
                        </div>
                        <div ref={rows} className="min-h-0 flex-1 overflow-y-auto overscroll-contain px-3 pb-6">
                            {found ? (
                                found.length ? <ul className="flex flex-col gap-0.5">{found.map(row)}</ul> : <p className="px-3 py-6 text-center text-[14px] text-ink-3">{t('help.none')}</p>
                            ) : (
                                help.chapters.map((c) => (
                                    <section key={c.id} className="mb-4">
                                        <h3 className="px-3 pb-1 text-[12px] font-semibold text-ink-3">{c.title}</h3>
                                        <ul className="flex flex-col gap-0.5">{topics.filter((x) => x.chapter === c.id).map(row)}</ul>
                                    </section>
                                ))
                            )}
                        </div>
                    </nav>
                    <div ref={article} className={cn('min-h-0 min-w-0 flex-1 overflow-y-auto overscroll-contain px-5 pb-8 sm:px-8', list && 'max-md:hidden')}>
                        <div className="flex flex-wrap items-center gap-2 pb-5">
                            <Button size="sm" icon={<List className="size-4" aria-hidden />} onClick={() => setList(true)} className="md:hidden">{t('help.topics')}</Button>
                            {topic.href && (!topic.can || canAny(topic.can.split('|'))) ? (
                                <Button
                                    size="sm" variant="tinted" icon={<ArrowUpRight className="size-4 rtl:-scale-x-100" aria-hidden />} data-testid="help-open-page"
                                    onClick={() => {
                                        onClose();
                                        router.visit(topic.href ?? '/');
                                    }}
                                >
                                    {t('help.page')}
                                </Button>
                            ) : null}
                            <Button size="sm" icon={<BookOpen className="size-4" aria-hidden />} onClick={() => setManual(true)} data-testid="help-manual">{t('help.manual')}</Button>
                        </div>
                        <p className="text-[13px] text-ink-3">{chapter?.title}</p>
                        <h2 className="help-title text-[24px] font-bold tracking-tight text-ink" data-testid="help-topic">{topic.title}</h2>
                        {/* our own text, built from docs/guides by scripts/guide/build_help.py */}
                        <div className="help-text" onClick={onArticleClick} dangerouslySetInnerHTML={{ __html: topic.html }} />
                        <div className="mt-10 grid gap-3 border-t border-line pt-5 sm:grid-cols-2">
                            {([['help.previous', topics[at - 1], ChevronLeft], ['help.next', topics[at + 1], ChevronRight]] as const).map(([label, x, Icon], i) =>
                                x ? (
                                    <button key={label} type="button" onClick={() => show(x.id)} className={cn('flex items-center gap-3 rounded-[14px] bg-active px-4 py-3 text-start transition hover:bg-hover', i === 1 && 'flex-row-reverse text-end sm:col-start-2')}>
                                        <Icon className="size-5 shrink-0 text-accent rtl:rotate-180" aria-hidden />
                                        <span className="min-w-0 flex-1">
                                            <span className="block text-[12px] text-ink-3">{t(label)}</span>
                                            <span className="block text-[14px] font-medium text-ink">{x.title}</span>
                                        </span>
                                    </button>
                                ) : null,
                            )}
                        </div>
                    </div>
                    {zoom ? (
                        <button type="button" onClick={() => setZoom(null)} aria-label={t('common.close')} data-testid="help-zoom" className="anim-fade absolute inset-0 z-10 overflow-auto bg-surface p-3 sm:p-5">
                            <img src={zoom.src} alt={zoom.alt} className="m-auto max-w-none max-md:h-[78dvh] md:max-h-full md:w-auto md:max-w-full" />
                        </button>
                    ) : null}
                    <PdfPreview open={manual} onClose={() => setManual(false)} title={t('help.manual')} src={`/help/manual?lang=${locale}#page=${topic.page}`} downloadName={`IMS-User-Manual-${locale}.pdf`} />
                </>
            )}
        </Modal>
    );
}
