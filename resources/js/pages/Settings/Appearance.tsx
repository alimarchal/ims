import { Monitor, Moon, Sun } from 'lucide-react';
import { router } from '@inertiajs/react';
import { Card, SegmentedControl } from '@/components/ui';
import SettingsLayout, { SettingsHeading } from '@/layouts/settings/SettingsLayout';
import { formatDate, formatMoney } from '@/lib/format';
import { useT, type Locale } from '@/lib/i18n';
import { useTheme, type ThemePref } from '@/lib/theme';

/** Settings > Appearance (starter kit `appearance-tabs`): theme, language and Urdu digits, saved on this device; language also on the user. */
export default function Appearance() {
    const { t, locale, setLocale, numerals, setNumerals } = useT();
    const theme = useTheme();
    const changeLocale = (v: Locale) => {
        setLocale(v);
        router.post('/locale', { locale: v }, { preserveScroll: true, preserveState: true });
    };

    return (
        <SettingsLayout>
            <Card>
                <SettingsHeading title={t('access.settings.appearance')} description={t('access.appearance.desc')} />
                <div className="flex flex-col gap-6">
                    <div>
                        <p className="mb-2 text-[13px] font-medium text-ink-2">{t('access.appearance.theme')}</p>
                        <SegmentedControl<ThemePref>
                            label={t('access.appearance.theme')}
                            value={theme.preference}
                            onChange={theme.set}
                            className="w-full sm:w-auto"
                            options={[
                                { value: 'light', label: t('theme.light'), icon: <Sun className="size-4" aria-hidden /> },
                                { value: 'dark', label: t('theme.dark'), icon: <Moon className="size-4" aria-hidden /> },
                                { value: 'system', label: t('theme.system'), icon: <Monitor className="size-4" aria-hidden /> },
                            ]}
                        />
                    </div>
                    <div>
                        <p className="mb-2 text-[13px] font-medium text-ink-2">{t('access.appearance.language')}</p>
                        <SegmentedControl<Locale>
                            label={t('access.appearance.language')}
                            value={locale}
                            onChange={changeLocale}
                            className="w-full sm:w-auto"
                            options={[
                                { value: 'en', label: 'English' },
                                { value: 'ur', label: <span className="font-urdu">اردو</span> },
                            ]}
                        />
                    </div>
                    <div>
                        <p className="mb-2 text-[13px] font-medium text-ink-2">{t('access.appearance.digits')}</p>
                        <SegmentedControl
                            label={t('access.appearance.digits')}
                            value={numerals}
                            onChange={setNumerals}
                            options={[
                                { value: 'latn', label: '0123' },
                                { value: 'arab', label: '۰۱۲۳' },
                            ]}
                        />
                        <p className="mt-1.5 text-[12px] text-ink-3">{t('access.appearance.digitsHint')}</p>
                    </div>
                    <div className="rounded-[14px] bg-surface-2 p-4">
                        <p className="text-[12px] font-semibold tracking-wide text-ink-3 uppercase">{t('access.appearance.preview')}</p>
                        <p className="mt-2 text-[15px] text-ink">
                            <span className="ltr-iso">{formatDate(new Date().toISOString())}</span> · <span className="ltr-iso">{formatMoney(12500)}</span>
                        </p>
                    </div>
                </div>
            </Card>
        </SettingsLayout>
    );
}
