import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Head, Link } from '@inertiajs/react';
import { ChevronLeft, Moon, Search, Sun } from 'lucide-react';
import { IconButton, Modal } from '@/components/ui';
import { BottomTabs } from '@/components/shell/BottomTabs';
import { BranchSwitcher } from '@/components/shell/BranchSwitcher';
import { Breadcrumbs, type Crumb } from '@/components/shell/Breadcrumbs';
import { CommandPalette } from '@/components/shell/CommandPalette';
import { FlashBridge } from '@/components/shell/FlashBridge';
import { NotificationBell } from '@/components/shell/NotificationBell';
import { OfflineBanner } from '@/components/shell/OfflineBanner';
import { Brand, SidebarNav } from '@/components/shell/Sidebar';
import { LanguageToggle, UserMenu } from '@/components/shell/UserMenu';
import { useHotkey } from '@/hooks/useHotkey';
import { useViewport } from '@/hooks/useMediaQuery';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { visibleNav } from '@/lib/nav';
import { usePermission } from '@/lib/permissions';
import { useShared } from '@/lib/shared';
import { useTheme } from '@/lib/theme';

export interface AppLayoutProps {
    /** Page title: <title>, header h1 and (by convention) the nav label. */
    title: string;
    /** One line under the title. */
    subtitle?: ReactNode;
    /** Page actions (primary action last). On phones they move under the title, full width. */
    actions?: ReactNode;
    crumbs?: Crumb[];
    /** Back link shown before the title on detail pages (phones especially). */
    backHref?: string;
    /** Remove the 1280 px max width (wide tables, schedules). */
    wide?: boolean;
    /** Narrow centred column (forms, wizards). */
    narrow?: boolean;
    children: ReactNode;
}

/**
 * Application shell (Inertia page wrapper; pages render `<AppLayout title=...>`).
 * Sidebar from the shared `nav` prop: >= 1024 px full sidebar, 768-1023 icon rail, < 768 bottom tab bar + drawer.
 * Header: global search / command palette (Ctrl/Cmd+K or "/"), branch switcher, language, theme, notifications, user menu.
 */
export default function AppLayout({ title, subtitle, actions, crumbs, backHref, wide, narrow, children }: AppLayoutProps) {
    const shared = useShared();
    const { t } = useT();
    const theme = useTheme();
    const { can } = usePermission();
    const viewport = useViewport();
    const [palette, setPalette] = useState(false);
    const [drawer, setDrawer] = useState(false);
    const nav = useMemo(() => visibleNav(shared.nav, can), [shared.nav, can]);
    const closePalette = useCallback(() => setPalette(false), []);
    const closeDrawer = useCallback(() => setDrawer(false), []);

    useHotkey('mod+k', () => setPalette((o) => !o));
    useHotkey('/', () => setPalette(true));
    useEffect(() => {
        if (viewport !== 'phone') setDrawer(false);
    }, [viewport]);

    const rail = viewport === 'tablet';
    const appName = shared.app.name;

    return (
        <div className="min-h-dvh">
            <Head title={title} />
            <FlashBridge />
            <a href="#main" className="no-print sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[80] focus:rounded-xl focus:bg-surface focus:px-4 focus:py-2.5 focus:text-sm focus:shadow-[var(--shadow-md)]">
                {t('shell.skip')}
            </a>

            {viewport !== 'phone' ? (
                <aside
                    className={cn('glass no-print fixed inset-y-0 start-0 z-30 flex flex-col border-e border-line px-3 pt-4 pb-3', rail ? 'w-[76px]' : 'w-64')}
                    style={{ background: 'var(--sidebar)' }}
                    data-testid="sidebar"
                    data-mode={rail ? 'rail' : 'full'}
                >
                    <SidebarNav nav={nav} company={shared.company} appName={appName} rail={rail} />
                </aside>
            ) : (
                <>
                    <Modal open={drawer} onClose={closeDrawer} placement="start" title={t('shell.menu')} hideClose={false}>
                        <SidebarNav nav={nav} company={shared.company} appName={appName} onNavigate={closeDrawer} />
                    </Modal>
                    <BottomTabs nav={nav} onMore={() => setDrawer(true)} />
                </>
            )}

            <div className={cn('print-shell-reset', viewport === 'desktop' ? 'ps-64' : viewport === 'tablet' ? 'ps-[76px]' : '')}>
                <OfflineBanner />
                <header className="glass no-print sticky top-0 z-20 border-b border-line">
                    <div className="flex h-14 items-center gap-1.5 px-3 sm:gap-2 sm:px-6 lg:px-8">
                        {viewport === 'phone' ? (
                            <div className="min-w-0 flex-1">
                                <Brand company={shared.company} appName={appName} dense />
                            </div>
                        ) : (
                            <button
                                type="button"
                                onClick={() => setPalette(true)}
                                aria-keyshortcuts="Control+K Meta+K /"
                                data-testid="global-search"
                                className="flex h-9 w-full max-w-md items-center gap-2.5 rounded-[11px] bg-active px-3 text-[14px] text-ink-3 transition hover:bg-[var(--border-strong)]"
                            >
                                <Search className="size-4 shrink-0" aria-hidden />
                                <span className="flex-1 truncate text-start">{t('palette.placeholder')}</span>
                                <kbd className="rounded-md bg-surface px-1.5 py-0.5 text-[11px] font-medium text-ink-3 shadow-[var(--shadow-xs)]">Ctrl K</kbd>
                            </button>
                        )}
                        <div className="hidden flex-1 md:block" />
                        {viewport === 'phone' ? <IconButton label={t('palette.open')} icon={<Search className="size-5" aria-hidden />} onClick={() => setPalette(true)} data-testid="global-search" /> : null}
                        <BranchSwitcher branch={shared.branch} compact={viewport === 'phone'} />
                        <LanguageToggle />
                        <IconButton
                            label={theme.resolved === 'dark' ? t('theme.light') : t('theme.dark')}
                            icon={theme.resolved === 'dark' ? <Sun className="size-[18px]" aria-hidden /> : <Moon className="size-[18px]" aria-hidden />}
                            onClick={theme.toggle}
                            className="max-sm:hidden"
                            data-testid="theme-toggle"
                        />
                        <NotificationBell />
                        <UserMenu user={shared.auth.user} />
                    </div>
                </header>

                <main
                    id="main"
                    tabIndex={-1}
                    className={cn(
                        'print-shell-reset mx-auto px-4 pt-5 pb-28 outline-none sm:px-6 sm:pt-7 md:pb-12 lg:px-8',
                        wide ? 'max-w-none' : narrow ? 'max-w-3xl' : 'max-w-[1280px] 3xl:max-w-[1560px]',
                    )}
                >
                    {crumbs ? <Breadcrumbs crumbs={crumbs} /> : null}
                    <div className="mb-5 flex flex-col gap-3 sm:mb-7 sm:flex-row sm:items-end sm:justify-between">
                        <div className="flex min-w-0 items-start gap-2">
                            {backHref ? (
                                <Link href={backHref} aria-label={t('common.back')} className="-ms-2 mt-0.5 grid size-10 shrink-0 place-items-center rounded-full text-accent hover:bg-hover">
                                    <ChevronLeft className="size-6 rtl:rotate-180" aria-hidden />
                                </Link>
                            ) : null}
                            <div className="min-w-0">
                                <h1 className="text-[26px] leading-tight font-bold tracking-tight text-ink sm:text-[30px]">{title}</h1>
                                {subtitle ? <div className="mt-1 text-[14px] text-ink-3">{subtitle}</div> : null}
                            </div>
                        </div>
                        {actions ? <div className="no-print flex flex-wrap items-center gap-2 max-sm:[&>*]:flex-1 sm:shrink-0 sm:flex-nowrap">{actions}</div> : null}
                    </div>
                    {children}
                </main>
            </div>
            <CommandPalette open={palette} onClose={closePalette} nav={nav} />
        </div>
    );
}
