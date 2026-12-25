import { useState, type ReactNode } from 'react';
import { Menu, Moon, PanelLeft, Search, Sun } from 'lucide-react';
import { Avatar, IconButton, Popover } from '@/components/ui';
import { Breadcrumbs, type Crumb } from '@/components/shell/Breadcrumbs';
import { NotificationBell } from '@/components/notifications/NotificationBell';
import { HelpButton } from '@/components/shell/Help';
import { ShortcutsDialog, UserMenuContent } from '@/components/shell/NavUser';
import { Brand } from '@/components/shell/Sidebar';
import { useSidebar } from '@/components/shell/SidebarContext';
import { LanguageToggle } from '@/components/shell/UserMenu';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { useShared } from '@/lib/shared';
import { useTheme } from '@/lib/theme';

/** Starter kit `SidebarTrigger`: Ctrl/Cmd+B does the same. */
export function SidebarTrigger({ className }: { className?: string }) {
    const sidebar = useSidebar();
    const { t } = useT();
    const phone = sidebar.viewport === 'phone';
    const label = phone ? t('shell.menu') : sidebar.state === 'expanded' ? t('access.sidebar.collapse') : t('access.sidebar.expand');
    return (
        <IconButton
            label={label}
            title={phone ? label : `${label} (${t('access.sidebar.shortcut')})`}
            icon={phone ? <Menu className="size-5" aria-hidden /> : <PanelLeft className="size-[18px] rtl:-scale-x-100" aria-hidden />}
            onClick={sidebar.toggle}
            aria-keyshortcuts={phone ? undefined : 'Control+B Meta+B'}
            aria-expanded={phone ? sidebar.openMobile : sidebar.state === 'expanded'}
            className={className}
            data-testid="sidebar-trigger"
        />
    );
}

/**
 * Starter kit `AppSidebarHeader`: sidebar trigger + breadcrumbs, then the global tools (search / command palette, header actions,
 * language, theme, notifications). On phones: menu, institute name, search and the account menu.
 */
export function AppSidebarHeader({ crumbs, onSearch, actions }: { crumbs: ReadonlyArray<Crumb>; onSearch: () => void; actions?: ReactNode }) {
    const sidebar = useSidebar();
    const shared = useShared();
    const theme = useTheme();
    const { t } = useT();
    const [shortcuts, setShortcuts] = useState(false);
    const phone = sidebar.viewport === 'phone';
    const user = shared.auth.user;

    return (
        <header className={cn('glass no-print sticky top-0 z-20 border-b border-line', !phone && 'rounded-t-[18px]')} data-testid="app-header">
            <div className="flex h-14 items-center gap-0.5 px-2 sm:gap-2 sm:px-4 lg:px-5">
                <SidebarTrigger className="shrink-0" />
                {phone ? (
                    <div className="min-w-0 flex-1">
                        <Brand company={shared.company} appName={shared.app.name} dense />
                    </div>
                ) : (
                    <>
                        <span className="mx-1 h-5 w-px shrink-0 bg-line" aria-hidden />
                        <Breadcrumbs crumbs={crumbs} min={1} className="mb-0 flex-1" />
                    </>
                )}
                <button
                    type="button"
                    onClick={onSearch}
                    aria-keyshortcuts="Control+K Meta+K /"
                    aria-label={t('palette.open')}
                    data-testid="global-search"
                    className={cn(
                        'flex shrink-0 items-center gap-2 rounded-[11px] text-[14px] text-ink-3 transition outline-none hover:bg-hover focus-visible:shadow-[var(--ring)]',
                        'size-10 justify-center lg:h-9 lg:w-60 lg:justify-start lg:bg-active lg:px-3 xl:w-80',
                    )}
                >
                    <Search className="size-[18px] shrink-0 lg:size-4" aria-hidden />
                    <span className="hidden flex-1 truncate text-start lg:block">{t('palette.placeholder')}</span>
                    <kbd className="hidden rounded-md bg-surface px-1.5 py-0.5 text-[11px] font-medium text-ink-3 shadow-[var(--shadow-xs)] lg:block" dir="ltr">Ctrl K</kbd>
                </button>
                {actions ? <div className="flex shrink-0 items-center gap-1.5">{actions}</div> : null}
                <HelpButton />
                <LanguageToggle />
                <IconButton
                    label={theme.resolved === 'dark' ? t('theme.light') : t('theme.dark')}
                    icon={theme.resolved === 'dark' ? <Sun className="size-[18px]" aria-hidden /> : <Moon className="size-[18px]" aria-hidden />}
                    onClick={theme.toggle}
                    className="max-sm:hidden"
                    data-testid="theme-toggle"
                />
                <NotificationBell />
                {phone && user ? (
                    <Popover
                        label={t('user.menu')}
                        role="menu"
                        align="end"
                        panelClassName="w-72 p-1.5"
                        trigger={(p) => (
                            <button {...p} type="button" aria-label={t('user.menu')} className="grid size-10 place-items-center rounded-full transition hover:bg-hover" data-testid="user-menu">
                                <Avatar name={user.name} size="sm" />
                            </button>
                        )}
                    >
                        {({ close }) => <UserMenuContent user={user} close={close} onShortcuts={() => setShortcuts(true)} />}
                    </Popover>
                ) : null}
            </div>
            <ShortcutsDialog open={shortcuts} onClose={() => setShortcuts(false)} />
        </header>
    );
}
