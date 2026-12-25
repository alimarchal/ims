import { useEffect, useRef, type ReactNode } from 'react';
import { Link, usePage } from '@inertiajs/react';
import { Bell, KeyRound, Palette, ShieldCheck, UserRound, type LucideIcon } from 'lucide-react';
import { SideHelp } from '@/components/settings/SettingsGroup';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

const ITEMS: Array<{ href: string; label: MessageKey; icon: LucideIcon; also?: string }> = [
    { href: '/settings/profile', label: 'access.settings.profile', icon: UserRound },
    { href: '/settings/password', label: 'access.settings.password', icon: KeyRound, also: '/account/password' },
    { href: '/settings/two-factor', label: 'access.settings.twoFactor', icon: ShieldCheck, also: '/account/two-factor' },
    { href: '/settings/appearance', label: 'access.settings.appearance', icon: Palette },
    { href: '/settings/notifications', label: 'access.settings.notifications', icon: Bell },
];

/**
 * "My settings" (starter kit `layouts/settings/layout.tsx`): a sub-navigation beside the section (pills that scroll sideways on
 * phones), inside the normal app shell, with a help column at the end on wide screens (`aside` replaces it). `hideNav` for the forced first-sign-in password change.
 */
export default function SettingsLayout({ children, hideNav, aside }: { children: ReactNode; hideNav?: boolean; aside?: ReactNode }) {
    const { url } = usePage();
    const { t } = useT();
    const path = url.split('?')[0] ?? '';
    const navRef = useRef<HTMLElement>(null);

    // phones: the pills scroll sideways; bring the current one into view
    useEffect(() => {
        const el = navRef.current?.querySelector<HTMLElement>('[aria-current="page"]');
        const nav = navRef.current;
        if (!el || !nav || nav.scrollWidth <= nav.clientWidth) return;
        const a = el.getBoundingClientRect();
        const b = nav.getBoundingClientRect();
        nav.scrollLeft += document.documentElement.dir === 'rtl' ? a.right - b.right + 16 : a.left - b.left - 16;
    }, [path]);

    return (
        <AppLayout title={t('access.settings.title')} subtitle={t('access.settings.subtitle')} crumbs={[{ label: t('access.settings.title'), href: '/settings/profile' }]}>
            <div className="flex flex-col gap-6 lg:flex-row lg:gap-8">
                {hideNav ? null : (
                    <aside className="lg:w-52 lg:shrink-0">
                        <nav ref={navRef} aria-label={t('access.settings.nav')} className="scrollbar-none -mx-4 flex gap-1.5 overflow-x-auto px-4 lg:mx-0 lg:flex-col lg:gap-0.5 lg:overflow-visible lg:px-0" data-testid="settings-nav">
                            {ITEMS.map((item) => {
                                const active = path === item.href || (item.also !== undefined && path === item.also);
                                return (
                                    <Link
                                        key={item.href}
                                        href={item.href}
                                        aria-current={active ? 'page' : undefined}
                                        className={cn(
                                            'flex h-10 shrink-0 items-center gap-2.5 rounded-full px-3.5 text-[14px] font-medium whitespace-nowrap transition lg:h-9 lg:rounded-[10px] lg:px-3 lg:text-[13.5px]',
                                            active ? 'bg-accent-soft text-accent' : 'bg-active text-ink-2 hover:text-ink lg:bg-transparent lg:hover:bg-hover',
                                        )}
                                    >
                                        <item.icon className="size-4 shrink-0" aria-hidden />
                                        {t(item.label)}
                                    </Link>
                                );
                            })}
                        </nav>
                    </aside>
                )}
                <div className="grid min-w-0 flex-1 items-start gap-5 xl:grid-cols-[minmax(0,1fr)_20rem]">
                    <section className="flex min-w-0 flex-col gap-6">{children}</section>
                    {aside ?? (
                        <SideHelp title={t('admin.goodToKnow')}>
                            <p>{t('admin.personal.help1')}</p>
                            <p>{t('admin.personal.help2')}</p>
                        </SideHelp>
                    )}
                </div>
            </div>
        </AppLayout>
    );
}

/** Section heading used inside settings pages (starter kit `HeadingSmall`). */
export function SettingsHeading({ title, description }: { title: string; description?: ReactNode }) {
    return (
        <header className="mb-4">
            <h2 className="text-[17px] font-semibold text-ink">{title}</h2>
            {description ? <p className="mt-0.5 text-[13.5px] text-ink-3">{description}</p> : null}
        </header>
    );
}
