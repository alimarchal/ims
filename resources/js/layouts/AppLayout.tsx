import { useCallback, useEffect, useMemo, useState, type ReactNode } from 'react';
import { Head, Link, usePage } from '@inertiajs/react';
import { ChevronLeft } from 'lucide-react';
import { AppSidebarHeader } from '@/components/shell/AppSidebarHeader';
import { BottomTabs } from '@/components/shell/BottomTabs';
import { Breadcrumbs, type Crumb } from '@/components/shell/Breadcrumbs';
import { CommandPalette } from '@/components/shell/CommandPalette';
import { FlashBridge } from '@/components/shell/FlashBridge';
import { OfflineBanner } from '@/components/shell/OfflineBanner';
import { AppSidebar } from '@/components/shell/Sidebar';
import { SidebarProvider, useSidebar } from '@/components/shell/SidebarContext';
import { useHotkey } from '@/hooks/useHotkey';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { activeItem, groupOf, recordUsage, visibleNav } from '@/lib/nav';
import { usePermission } from '@/lib/permissions';
import { useShared } from '@/lib/shared';

export interface AppLayoutProps {
    /** Page title: <title>, header h1 and the last breadcrumb. */
    title: string;
    /** One line under the title. */
    subtitle?: ReactNode;
    /** Page actions (primary action last). On phones they move under the title, full width. */
    actions?: ReactNode;
    /** Breadcrumb trail before the current page; without it the trail comes from the menu (group / screen / title). */
    crumbs?: Crumb[];
    /** Back link shown before the title on detail pages (phones especially). */
    backHref?: string;
    /** Remove the 1280 px max width (wide tables, schedules). */
    wide?: boolean;
    /** Narrow centred column (forms, wizards). */
    narrow?: boolean;
    /** Extra tools in the top bar (beside search), e.g. a page-level toggle. Keep it to one or two icon buttons. */
    headerActions?: ReactNode;
    children: ReactNode;
}

/**
 * Application shell, ported from the Laravel React starter kit's sidebar layout (AppShell > AppSidebar + AppContent > AppSidebarHeader)
 * onto our UI kit: collapsible sidebar (icons, Ctrl/Cmd+B, remembered), inset content card, breadcrumbs header, phone sheet + tab bar.
 * Pages keep using `<AppLayout title actions crumbs wide>`.
 */
export default function AppLayout(props: AppLayoutProps) {
    return (
        <SidebarProvider>
            <Shell {...props} />
        </SidebarProvider>
    );
}

function Shell({ title, subtitle, actions, crumbs, backHref, wide, narrow, headerActions, children }: AppLayoutProps) {
    const shared = useShared();
    const { url } = usePage();
    const { t, pick } = useT();
    const { can } = usePermission();
    const sidebar = useSidebar();
    const [palette, setPalette] = useState(false);
    const nav = useMemo(() => visibleNav(shared.nav, can), [shared.nav, can]);
    const closePalette = useCallback(() => setPalette(false), []);
    const current = activeItem(nav, url);
    const home = nav[0]?.items[0]?.href ?? '/dashboard';

    useHotkey('mod+k', () => setPalette((o) => !o));
    useHotkey('/', () => setPalette(true));

    useEffect(() => {
        if (current) recordUsage(current.key);
    }, [current?.key]); // eslint-disable-line react-hooks/exhaustive-deps

    const trail = useMemo<Crumb[]>(() => {
        if (crumbs?.length) {
            const last = crumbs[crumbs.length - 1];
            return last?.label === title ? crumbs : [...crumbs, { label: title }];
        }
        const group = groupOf(nav, current?.key);
        const out: Crumb[] = [];
        if (group && nav.length > 1) out.push({ label: pick(group.label) });
        if (current) out.push({ label: pick(current.label), href: current.href });
        if (!current || pick(current.label) !== title) out.push({ label: title });
        return out;
    }, [crumbs, title, nav, current, pick]);

    const phone = sidebar.viewport === 'phone';
    const collapsed = sidebar.state === 'collapsed' || sidebar.floating;
    const sidebarProps = { nav, company: shared.company, branch: shared.branch, user: shared.auth.user, appName: shared.app.name, home };

    return (
        <div className={cn('min-h-dvh', !phone && 'bg-[color-mix(in_srgb,var(--surface-3)_55%,var(--bg))]')} data-sidebar={sidebar.state}>
            <Head title={title} />
            <FlashBridge />
            <a href="#main" className="no-print sr-only focus:not-sr-only focus:fixed focus:start-3 focus:top-3 focus:z-[80] focus:rounded-xl focus:bg-surface focus:px-4 focus:py-2.5 focus:text-sm focus:shadow-[var(--shadow-md)]">
                {t('shell.skip')}
            </a>

            <AppSidebar {...sidebarProps} />
            {phone ? <BottomTabs nav={nav} onMore={() => sidebar.setOpenMobile(true)} /> : null}

            {/* AppContent variant="sidebar": the inset card */}
            <div className={cn('print-shell-reset transition-[padding] duration-200 ease-[var(--ease-out)]', phone ? '' : collapsed ? 'ps-16' : 'ps-64')}>
                <div
                    className={cn(
                        'print-shell-reset flex min-h-dvh min-w-0 flex-col bg-bg',
                        !phone && 'm-2 ms-0 min-h-[calc(100dvh-1rem)] rounded-[18px] shadow-[var(--shadow-sm)] [overflow-x:clip]',
                    )}
                >
                    <AppSidebarHeader crumbs={trail} onSearch={() => setPalette(true)} actions={headerActions} />
                    <OfflineBanner />
                    <main
                        id="main"
                        tabIndex={-1}
                        className={cn(
                            'print-shell-reset mx-auto w-full flex-1 px-4 pt-5 pb-28 outline-none sm:px-6 sm:pt-6 md:pb-12 lg:px-8',
                            wide ? 'max-w-none' : narrow ? 'max-w-3xl' : 'max-w-[1280px] 3xl:max-w-[1560px]',
                        )}
                    >
                        {phone && crumbs ? <Breadcrumbs crumbs={crumbs} /> : null}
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
            </div>
            <CommandPalette open={palette} onClose={closePalette} nav={nav} />
        </div>
    );
}
