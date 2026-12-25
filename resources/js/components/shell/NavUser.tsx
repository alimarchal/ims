import { useState } from 'react';
import { router } from '@inertiajs/react';
import { ChevronsUpDown, CircleHelp, Keyboard, KeyRound, LogOut, Monitor, Moon, Palette, Sun, UserRound } from 'lucide-react';
import { Avatar, MenuItem, MenuLabel, MenuSeparator, Modal, Popover, SegmentedControl } from '@/components/ui';
import { openHelp } from '@/components/shell/Help';
import { cn } from '@/lib/cn';
import { useT } from '@/lib/i18n';
import { useTheme, type ThemePref } from '@/lib/theme';
import type { AuthUser } from '@/types/core';

/** Name + e-mail block (starter kit `UserInfo`). */
export function UserInfo({ user, showEmail = true }: { user: AuthUser; showEmail?: boolean }) {
    return (
        <span className="flex min-w-0 flex-1 items-center gap-2.5 text-start">
            <Avatar name={user.name} size="sm" />
            <span className="grid min-w-0 flex-1 leading-tight">
                <span className="truncate text-[13.5px] font-semibold text-ink">{user.name}</span>
                {showEmail ? (
                    <span className="truncate text-[12px] text-ink-3">
                        <span className="ltr-iso">{user.email}</span>
                    </span>
                ) : null}
            </span>
        </span>
    );
}

/** Menu body shared by the sidebar footer (NavUser) and the phone header avatar (starter kit `UserMenuContent`). */
export function UserMenuContent({ user, close, onShortcuts }: { user: AuthUser; close: () => void; onShortcuts: () => void }) {
    const { t, locale, setLocale, numerals, setNumerals } = useT();
    const theme = useTheme();
    const go = (href: string) => {
        close();
        router.visit(href);
    };
    return (
        <div className="flex flex-col">
            <div className="px-2 py-2">
                <UserInfo user={user} />
            </div>
            <MenuSeparator />
            <div className="px-2 pt-1 pb-2">
                <SegmentedControl<ThemePref>
                    label={t('user.appearance')}
                    value={theme.preference}
                    onChange={theme.set}
                    size="sm"
                    className="w-full"
                    options={[
                        { value: 'light', label: t('theme.light'), icon: <Sun className="size-3.5" aria-hidden /> },
                        { value: 'dark', label: t('theme.dark'), icon: <Moon className="size-3.5" aria-hidden /> },
                        { value: 'system', label: t('theme.system'), icon: <Monitor className="size-3.5" aria-hidden /> },
                    ]}
                />
            </div>
            <div className="flex gap-2 px-2 pb-2">
                <SegmentedControl
                    label={t('user.language')}
                    value={locale}
                    onChange={setLocale}
                    size="sm"
                    className="flex-1"
                    options={[
                        { value: 'en', label: 'English' },
                        { value: 'ur', label: <span className="font-urdu">اردو</span> },
                    ]}
                />
                {locale === 'ur' ? (
                    <SegmentedControl
                        label={t('user.numerals')}
                        value={numerals}
                        onChange={setNumerals}
                        size="sm"
                        options={[
                            { value: 'latn', label: '123' },
                            { value: 'arab', label: '۱۲۳' },
                        ]}
                    />
                ) : null}
            </div>
            <MenuSeparator />
            <MenuLabel>{t('access.user.settings')}</MenuLabel>
            <MenuItem icon={<UserRound className="size-4" aria-hidden />} onClick={() => go('/settings/profile')}>
                {t('access.user.profile')}
            </MenuItem>
            <MenuItem icon={<KeyRound className="size-4" aria-hidden />} onClick={() => go('/settings/password')}>
                {t('access.user.security')}
            </MenuItem>
            <MenuItem icon={<Palette className="size-4" aria-hidden />} onClick={() => go('/settings/appearance')}>
                {t('access.user.appearance')}
            </MenuItem>
            <MenuItem
                icon={<Keyboard className="size-4" aria-hidden />}
                className="max-md:hidden"
                onClick={() => {
                    close();
                    onShortcuts();
                }}
            >
                {t('access.user.shortcuts')}
            </MenuItem>
            <MenuItem
                icon={<CircleHelp className="size-4" aria-hidden />}
                onClick={() => {
                    close();
                    openHelp('read-pictures');
                }}
            >
                {t('help.menu')}
            </MenuItem>
            <MenuSeparator />
            <MenuItem
                icon={<LogOut className="size-4" aria-hidden />}
                danger
                data-testid="logout-button"
                onClick={() => {
                    close();
                    router.flushAll();
                    router.post('/logout');
                }}
            >
                {t('user.signOut')}
            </MenuItem>
        </div>
    );
}

export function ShortcutsDialog({ open, onClose }: { open: boolean; onClose: () => void }) {
    const { t } = useT();
    const rows: Array<[string[], string]> = [
        [['Ctrl', 'K'], t('access.shortcuts.search')],
        [['/'], t('access.shortcuts.search')],
        [['?'], t('help.open')],
        [['Ctrl', 'B'], t('access.shortcuts.sidebar')],
        [['Esc'], t('access.shortcuts.close')],
    ];
    return (
        <Modal open={open} onClose={onClose} title={t('access.shortcuts.title')} size="sm">
            <ul className="flex flex-col divide-y divide-line">
                {rows.map(([keys, label], i) => (
                    <li key={i} className="flex items-center justify-between gap-4 py-2.5 text-[14px] text-ink-2">
                        <span>{label}</span>
                        <span className="flex shrink-0 gap-1" dir="ltr">
                            {keys.map((k) => (
                                <kbd key={k} className="rounded-md bg-surface-2 px-1.5 py-0.5 text-[12px] font-medium text-ink shadow-[var(--shadow-xs)]">
                                    {k}
                                </kbd>
                            ))}
                        </span>
                    </li>
                ))}
            </ul>
        </Modal>
    );
}

/** Sidebar footer account button (starter kit `NavUser`): opens upwards; avatar only when the sidebar is collapsed. */
export function NavUser({ user, collapsed }: { user: AuthUser | null; collapsed?: boolean }) {
    const { t } = useT();
    const [shortcuts, setShortcuts] = useState(false);
    if (!user) return null;
    return (
        <>
            <Popover
                label={t('user.menu')}
                role="menu"
                placement="top"
                align="start"
                className="block w-full"
                panelClassName="w-72 p-1.5"
                trigger={(p, s) => (
                    <button
                        {...p}
                        type="button"
                        aria-label={t('user.menu')}
                        data-testid="user-menu"
                        className={cn(
                            'flex w-full items-center gap-2 rounded-[12px] text-start transition outline-none hover:bg-hover focus-visible:shadow-[var(--ring)]',
                            collapsed ? 'size-10 justify-center p-0' : 'h-12 px-2',
                            s.open && 'bg-active',
                        )}
                    >
                        {collapsed ? <UserInfoAvatar user={user} /> : <UserInfo user={user} />}
                        {collapsed ? null : <ChevronsUpDown className="size-4 shrink-0 text-ink-3" aria-hidden />}
                    </button>
                )}
            >
                {({ close }) => <UserMenuContent user={user} close={close} onShortcuts={() => setShortcuts(true)} />}
            </Popover>
            <ShortcutsDialog open={shortcuts} onClose={() => setShortcuts(false)} />
        </>
    );
}

function UserInfoAvatar({ user }: { user: AuthUser }) {
    return <Avatar name={user.name} size="sm" />;
}
