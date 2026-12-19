import { useEffect, type ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { BookOpen, CalendarClock, Phone, UserPlus } from 'lucide-react';
import { FlashBridge } from '@/components/shell/FlashBridge';
import { BrandMark } from '@/components/shell/Sidebar';
import { LanguageToggle } from '@/components/shell/UserMenu';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

export interface Institute {
    name: string;
    short_name: string | null;
    logo_url: string | null;
    phone: string | null;
}

export interface PublicBranch {
    id: string;
    name: string;
    city: string | null;
    address: string | null;
    phone: string | null;
}

const PAGE_ICON = { register: UserPlus, book: CalendarClock, courses: BookOpen } as const;
const PAGE_LABEL: Record<string, MessageKey> = { register: 'online.pub.registerTitle', book: 'online.pub.bookTitle', courses: 'online.pub.coursesTitle' };

/**
 * Public (no login) page shell: institute mark and name, language switch, one narrow column (phone first), and links to the other pages the
 * campaign link opens. Server flash (rule refusals, success) is shown through the shared FlashBridge.
 */
export function PublicLayout({
    institute, title, lead, children, code, pages = [], current, lang, phone,
}: {
    institute: Institute; title: string; lead?: ReactNode; children: ReactNode; code?: string; pages?: string[]; current?: string; lang?: 'en' | 'ur' | null; phone?: string | null;
}) {
    const { t, setLocale, locale } = useT();
    useEffect(() => {
        if (lang && lang !== locale) setLocale(lang);
        // only the first render: the visitor's own switch wins afterwards
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, []);
    const name = institute.short_name || institute.name;
    const others = pages.filter((p) => p !== current);
    const call = phone || institute.phone;

    return (
        <div className="min-h-dvh bg-bg bg-[radial-gradient(900px_420px_at_50%_-120px,rgb(10_132_255/0.10),transparent)]">
            <Head title={`${title} · ${name}`} />
            <FlashBridge />
            <header className="sticky top-0 z-20 border-b border-line/60 bg-bg/80 backdrop-blur-xl">
                <div className="mx-auto flex h-14 max-w-[640px] items-center gap-3 px-4">
                    <BrandMark company={{ name: institute.name, short_name: institute.short_name ?? institute.name, logo_url: institute.logo_url }} />
                    <span dir="auto" className="min-w-0 flex-1 truncate text-[15px] font-semibold text-ink">{name}</span>
                    {call ? (
                        <a href={`tel:${call.replace(/[^\d+]/g, '')}`} className="inline-flex h-10 items-center gap-1.5 rounded-full px-3 text-[13px] font-medium text-accent hover:bg-hover" aria-label={t('online.pub.call')}>
                            <Phone className="size-4" aria-hidden />
                            <span className="max-[380px]:sr-only">{t('online.pub.call')}</span>
                        </a>
                    ) : null}
                    <LanguageToggle />
                </div>
            </header>

            <main className="mx-auto max-w-[640px] px-4 pt-6 pb-16 sm:pt-10">
                <div className="mb-6 space-y-1.5 px-1">
                    <h1 className="text-[28px] leading-tight font-bold tracking-tight text-ink sm:text-[32px]">{title}</h1>
                    {lead ? <p className="text-[15px] text-ink-2">{lead}</p> : null}
                </div>
                {children}

                {code && others.length > 0 ? (
                    <nav className="mt-8 space-y-2" aria-label={t('online.pub.otherPages')}>
                        <p className="px-1 text-[12px] font-semibold tracking-wide text-ink-3 uppercase">{t('online.pub.otherPages')}</p>
                        <div className="grid gap-2 sm:grid-cols-2">
                            {others.map((p) => {
                                const Icon = PAGE_ICON[p as keyof typeof PAGE_ICON] ?? BookOpen;
                                return (
                                    <Link key={p} href={`/j/${code}/${p}`} className="flex items-center gap-3 rounded-[14px] border border-line bg-surface px-4 py-3 text-[15px] font-medium text-ink shadow-[var(--shadow-xs)] transition hover:bg-hover">
                                        <Icon className="size-5 text-accent" aria-hidden />
                                        {t(PAGE_LABEL[p] ?? 'online.pub.coursesTitle')}
                                    </Link>
                                );
                            })}
                        </div>
                    </nav>
                ) : null}
            </main>
        </div>
    );
}

/** A white rounded group with an optional small heading (iOS settings style). */
export function Group({ title, children, className }: { title?: string; children: ReactNode; className?: string }) {
    return (
        <section className={cn('space-y-2', className)}>
            {title ? <h2 className="px-1 text-[13px] font-semibold tracking-wide text-ink-3 uppercase">{title}</h2> : null}
            <div className="space-y-4 rounded-[18px] border border-line bg-surface p-4 shadow-[var(--shadow-xs)] sm:p-5">{children}</div>
        </section>
    );
}

/** Big tappable choice (branch, purpose, day). */
export function ChoiceTile({ selected, onClick, title, subtitle, disabled, className }: { selected: boolean; onClick: () => void; title: ReactNode; subtitle?: ReactNode; disabled?: boolean; className?: string }) {
    return (
        <button
            type="button"
            role="radio"
            aria-checked={selected}
            disabled={disabled}
            onClick={onClick}
            className={cn(
                'flex min-h-11 flex-col items-start justify-center rounded-[14px] border px-3.5 py-2.5 text-start transition disabled:cursor-not-allowed disabled:opacity-40',
                selected ? 'border-accent-solid bg-accent-soft text-ink shadow-[0_0_0_1px_var(--accent-solid)]' : 'border-line bg-surface text-ink hover:bg-hover',
                className,
            )}
        >
            <span className="text-[15px] font-semibold">{title}</span>
            {subtitle ? <span className="text-[12px] text-ink-3">{subtitle}</span> : null}
        </button>
    );
}

/** Branch picker shown when a link serves several branches. */
export function BranchPicker({ branches, value, onChange, error }: { branches: PublicBranch[]; value: string; onChange: (id: string) => void; error?: string }) {
    const { t } = useT();
    if (branches.length < 2) return null;
    return (
        <Group title={t('online.pub.chooseBranch')}>
            <div role="radiogroup" aria-label={t('online.pub.branch')} className="grid gap-2 sm:grid-cols-2">
                {branches.map((b) => (
                    <ChoiceTile key={b.id} selected={value === b.id} onClick={() => onChange(b.id)} title={<span dir="auto">{b.name}</span>} subtitle={<span dir="auto">{b.address || b.city || ''}</span>} />
                ))}
            </div>
            {error ? <p role="alert" className="text-[12px] text-danger">{error}</p> : null}
        </Group>
    );
}
