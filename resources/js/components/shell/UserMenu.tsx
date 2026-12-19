import { cn } from '@/lib/cn';
import { router } from '@inertiajs/react';
import { Languages, LogOut, Monitor, Moon, Sun, UserRound } from 'lucide-react';
import { Avatar, MenuItem, MenuLabel, MenuSeparator, Popover, SegmentedControl } from '@/components/ui';
import { useT } from '@/lib/i18n';
import { useTheme, type ThemePref } from '@/lib/theme';
import type { AuthUser } from '@/types/core';

/** Backend contract: POST /logout (Laravel default), GET /profile. */
export function UserMenu({ user }: { user: AuthUser | null }) {
    const { t, locale, setLocale, numerals, setNumerals } = useT();
    const theme = useTheme();
    if (!user) return null;
    return (
        <Popover
            label={t('user.menu')}
            align="end"
            panelClassName="w-72 p-2"
            trigger={(p) => (
                <button {...p} type="button" aria-label={t('user.menu')} className="grid size-10 place-items-center rounded-full transition hover:bg-hover lg:size-9" data-testid="user-menu">
                    <Avatar name={user.name} size="sm" />
                </button>
            )}
        >
            {({ close }) => (
                <div className="flex flex-col">
                    <div className="flex items-center gap-3 px-2 py-2">
                        <Avatar name={user.name} size="md" />
                        <div className="min-w-0">
                            <p className="truncate text-[14px] font-semibold text-ink">{user.name}</p>
                            <p className="truncate text-[12px] text-ink-3"><span className="ltr-iso">{user.email}</span></p>
                        </div>
                    </div>
                    <MenuSeparator />
                    <MenuLabel>{t('user.appearance')}</MenuLabel>
                    <div className="px-2 pb-2">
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
                    <MenuLabel>{t('user.language')}</MenuLabel>
                    <div className="px-2 pb-2">
                        <SegmentedControl
                            label={t('user.language')}
                            value={locale}
                            onChange={setLocale}
                            size="sm"
                            className="w-full"
                            options={[
                                { value: 'en', label: 'English' },
                                { value: 'ur', label: <span className="font-urdu">اردو</span> },
                            ]}
                        />
                    </div>
                    {locale === 'ur' ? (
                        <div className="px-2 pb-2">
                            <SegmentedControl
                                label={t('user.numerals')}
                                value={numerals}
                                onChange={setNumerals}
                                size="sm"
                                className="w-full"
                                options={[
                                    { value: 'latn', label: '123' },
                                    { value: 'arab', label: '۱۲۳' },
                                ]}
                            />
                        </div>
                    ) : null}
                    <MenuSeparator />
                    <MenuItem icon={<UserRound className="size-4" aria-hidden />} onClick={() => { close(); router.visit('/settings/profile'); }}>
                        {t('user.profile')}
                    </MenuItem>
                    <MenuItem icon={<LogOut className="size-4" aria-hidden />} danger onClick={() => { close(); router.post('/logout'); }}>
                        {t('user.signOut')}
                    </MenuItem>
                </div>
            )}
        </Popover>
    );
}

/** One-tap EN <-> اردو toggle for the header (reception staff switch often). */
export function LanguageToggle() {
    const { locale, setLocale, t } = useT();
    return (
        <button
            type="button"
            onClick={() => setLocale(locale === 'ur' ? 'en' : 'ur')}
            aria-label={t('user.language')}
            title={t('user.language')}
            className="inline-flex h-10 items-center gap-1 rounded-full px-2.5 text-[13px] font-semibold text-ink-2 transition hover:bg-hover lg:h-9"
            data-testid="lang-toggle"
        >
            <Languages className="size-[18px]" aria-hidden />
            <span className={cn('max-[400px]:sr-only', locale === 'ur' ? '' : 'font-urdu')}>{locale === 'ur' ? 'EN' : 'اردو'}</span>
        </button>
    );
}
