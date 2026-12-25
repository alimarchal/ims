import { Monitor, Moon, Sun } from 'lucide-react';
import { router } from '@inertiajs/react';
import { SegmentedControl } from '@/components/ui';
import { SettingRow, SettingsGroup } from '@/components/settings/SettingsGroup';
import SettingsLayout from '@/layouts/settings/SettingsLayout';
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
            <SettingsGroup title={t('access.settings.appearance')} description={t('access.appearance.desc')}>
                <SettingRow label={t('access.appearance.theme')} stacked>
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
                </SettingRow>
                <SettingRow label={t('access.appearance.language')}>
                    <SegmentedControl<Locale>
                        label={t('access.appearance.language')}
                        value={locale}
                        onChange={changeLocale}
                        className="w-full"
                        options={[
                            { value: 'en', label: 'English' },
                            { value: 'ur', label: <span className="font-urdu">اردو</span> },
                        ]}
                    />
                </SettingRow>
                <SettingRow label={t('access.appearance.digits')} help={t('access.appearance.digitsHint')}>
                    <SegmentedControl
                        label={t('access.appearance.digits')}
                        value={numerals}
                        onChange={setNumerals}
                        className="w-full"
                        options={[
                            { value: 'latn', label: '0123' },
                            { value: 'arab', label: '۰۱۲۳' },
                        ]}
                    />
                </SettingRow>
                <SettingRow label={t('access.appearance.preview')}>
                    <p className="text-[15px] text-ink sm:text-end">
                        <span className="ltr-iso">{formatDate(new Date().toISOString())}</span> · <span className="ltr-iso">{formatMoney(12500)}</span>
                    </p>
                </SettingRow>
            </SettingsGroup>
        </SettingsLayout>
    );
}
