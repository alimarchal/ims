import { useEffect, type FormEvent, type ReactNode } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Button, Card, Input, Select, Switch } from '@/components/ui';
import { SettingRow, SettingsGroup, SideHelp } from '@/components/settings/SettingsGroup';
import { FormActions } from '@/components/form/FormSection';
import AppLayout from '@/layouts/AppLayout';
import { cn } from '@/lib/cn';
import { useT, type MessageKey } from '@/lib/i18n';

interface Values {
    'calendar.weekly_off_days': number[];
    'locale.currency': string;
    'locale.timezone': string;
    'locale.date_format': string;
    'locale.default_language': 'en' | 'ur';
    'finance.fiscal_year_start_month': number;
    'billing.manual_discount_enabled': boolean;
    'billing.manual_discount_max_percent': number;
    'security.password_max_age_days': number;
    'security.two_factor_required': boolean;
}

interface Props {
    branch_id: string | null;
    branches: { id: string; name: string; code: string }[];
    values: Values;
    /** Institute-wide values while a branch is edited. */
    institute: Values | null;
    overridden: string[];
    options: { timezones: string[]; date_formats: string[] };
}

const DATE_EXAMPLES: Record<string, string> = { 'd-m-Y': '31-12-2026', 'd/m/Y': '31/12/2026', 'Y-m-d': '2026-12-31', 'd M Y': '31 Dec 2026' };

/** General settings: calendar, region, money, discounts, security. For one branch only the differing values are stored. */
export default function SettingsEdit({ branch_id, branches, values, institute, overridden, options }: Props) {
    const { t } = useT();
    const form = useForm({ branch_id: branch_id ?? '', values });
    // after saving (or changing the branch) the server's values are the new starting point; a validation error keeps the input
    useEffect(() => {
        form.setDefaults({ branch_id: branch_id ?? '', values });
        form.setData({ branch_id: branch_id ?? '', values });
        // eslint-disable-next-line react-hooks/exhaustive-deps
    }, [branch_id, JSON.stringify(values)]);

    const v = form.data.values;
    const errors = form.errors as Record<string, string | undefined>;
    const set = <K extends keyof Values>(key: K, value: Values[K]) => form.setData('values', { ...form.data.values, [key]: value });
    const row = (key: keyof Values, label: string, help: string | undefined, control: ReactNode, layout: 'stacked' | 'inline' | null = null) => (
        <SettingRow
            label={label}
            help={help}
            error={errors[`values.${key}`]}
            stacked={layout === 'stacked'}
            inline={layout === 'inline'}
            note={institute && overridden.includes(key) ? (
                <>
                    {t('core.settings.overridden')}{' '}
                    <button type="button" className="font-semibold underline-offset-2 hover:underline" onClick={() => set(key, institute[key])}>{t('admin.settings.useInstitute')}</button>
                </>
            ) : undefined}
        >
            {control}
        </SettingRow>
    );

    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/admin/settings', { preserveScroll: true });
    };

    return (
        <AppLayout title={t('core.settings.title')} subtitle={t('core.settings.subtitle')} crumbs={[{ label: t('admin.hub.title'), href: '/admin/setup' }]}>
            <form noValidate onSubmit={submit} className="flex flex-col gap-6">
                <Card className="grid items-end gap-4 md:grid-cols-[minmax(0,22rem)_minmax(0,1fr)]">
                    <Select
                        label={t('core.settings.scope')}
                        value={branch_id ?? ''}
                        options={[{ value: '', label: t('core.settings.companyWide') }, ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]}
                        onChange={(e) => router.get('/admin/settings', e.target.value ? { branch_id: e.target.value } : {})}
                    />
                    <p className="text-[13px] text-ink-3 md:pb-2.5">{branch_id ? t('admin.settings.branchHelp') : t('admin.settings.instituteHelp')}</p>
                </Card>

                <div className="grid items-start gap-6 xl:grid-cols-2">
                    <div className="flex min-w-0 flex-col gap-6">
                        <SettingsGroup id="regional" title={t('admin.settings.regional')} description={t('admin.settings.regionalHelp')}>
                            {row('locale.default_language', t('core.settings.language'), t('admin.settings.languageHelp'),
                                <Select label={t('core.settings.language')} hideLabel value={v['locale.default_language']} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} onChange={(e) => set('locale.default_language', e.target.value as 'en' | 'ur')} />)}
                            {row('locale.timezone', t('core.settings.timezone'), t('admin.settings.timezoneHelp'),
                                <Select label={t('core.settings.timezone')} hideLabel value={v['locale.timezone']} options={options.timezones.map((z) => ({ value: z, label: z.replace(/_/g, ' ') }))} onChange={(e) => set('locale.timezone', e.target.value)} />)}
                            {row('locale.date_format', t('core.settings.dateFormat'), undefined,
                                <Select label={t('core.settings.dateFormat')} hideLabel value={v['locale.date_format']} options={options.date_formats.map((f) => ({ value: f, label: DATE_EXAMPLES[f] ?? f }))} onChange={(e) => set('locale.date_format', e.target.value)} />)}
                            {row('locale.currency', t('core.settings.currency'), t('admin.settings.currencyHelp'),
                                <Input label={t('core.settings.currency')} hideLabel dir="ltr" maxLength={3} value={v['locale.currency']} onChange={(e) => set('locale.currency', e.target.value.toUpperCase())} />)}
                        </SettingsGroup>

                        <SettingsGroup id="calendar" title={t('admin.settings.calendar')} description={t('admin.settings.calendarHelp')}>
                            {row('calendar.weekly_off_days', t('core.settings.weeklyOff'), t('admin.settings.weeklyOffHelp'),
                                <div className="grid grid-cols-4 gap-2 sm:grid-cols-7" role="group" aria-label={t('core.settings.weeklyOff')}>
                                    {[1, 2, 3, 4, 5, 6, 0].map((d) => {
                                        const on = v['calendar.weekly_off_days'].includes(d);
                                        return (
                                            <button
                                                key={d}
                                                type="button"
                                                aria-pressed={on}
                                                onClick={() => set('calendar.weekly_off_days', on ? v['calendar.weekly_off_days'].filter((x) => x !== d) : [...v['calendar.weekly_off_days'], d].sort((a, b) => a - b))}
                                                className={cn('h-11 truncate rounded-[10px] px-1 text-[13px] font-medium transition lg:h-9', on ? 'bg-accent-solid text-white' : 'bg-active text-ink-2 hover:text-ink')}
                                            >
                                                {t(`core.day.${d}` as MessageKey)}
                                            </button>
                                        );
                                    })}
                                </div>, 'stacked')}
                        </SettingsGroup>
                    </div>

                    <div className="flex min-w-0 flex-col gap-6">
                        <SettingsGroup id="discounts" title={t('admin.settings.discounts')} description={t('admin.settings.discountsHelp')}>
                            {row('billing.manual_discount_enabled', t('admin.settings.manualDiscount'), t('admin.settings.manualDiscountHelp'),
                                <Switch hideLabel label={t('admin.settings.manualDiscount')} checked={v['billing.manual_discount_enabled']} onChange={(x) => set('billing.manual_discount_enabled', x)} />, 'inline')}
                            {row('billing.manual_discount_max_percent', t('admin.settings.manualDiscountMax'), t('admin.settings.manualDiscountMaxHelp'),
                                <Input
                                    label={t('admin.settings.manualDiscountMax')} hideLabel type="number" inputMode="numeric" min={0} max={100} trailing="%" dir="ltr"
                                    disabled={!v['billing.manual_discount_enabled']} value={v['billing.manual_discount_max_percent']}
                                    onChange={(e) => set('billing.manual_discount_max_percent', Number(e.target.value))}
                                />)}
                        </SettingsGroup>

                        <SettingsGroup id="finance" title={t('admin.settings.finance')}>
                            {row('finance.fiscal_year_start_month', t('core.settings.fiscal'), t('admin.settings.fiscalHelp'),
                                <Select
                                    label={t('core.settings.fiscal')} hideLabel value={v['finance.fiscal_year_start_month']}
                                    options={Array.from({ length: 12 }, (_, i) => ({ value: String(i + 1), label: t(`admin.month.${i + 1}` as MessageKey) }))}
                                    onChange={(e) => set('finance.fiscal_year_start_month', Number(e.target.value))}
                                />)}
                        </SettingsGroup>

                        <SettingsGroup id="security" title={t('admin.settings.security')} description={t('admin.settings.securityHelp')}>
                            {row('security.two_factor_required', t('core.settings.twofa'), t('admin.settings.twofaHelp'),
                                <Switch hideLabel label={t('core.settings.twofa')} checked={v['security.two_factor_required']} onChange={(x) => set('security.two_factor_required', x)} />, 'inline')}
                            {row('security.password_max_age_days', t('admin.settings.passwordAge'), t('admin.settings.passwordAgeHelp'),
                                <Input
                                    label={t('admin.settings.passwordAge')} hideLabel type="number" inputMode="numeric" min={0} max={365} dir="ltr" value={v['security.password_max_age_days']}
                                    onChange={(e) => set('security.password_max_age_days', Number(e.target.value))}
                                />)}
                        </SettingsGroup>

                        <SideHelp title={t('admin.settings.elsewhere')}>
                            <p>{t('admin.settings.elsewhereText')}</p>
                        </SideHelp>
                    </div>
                </div>

                <FormActions>
                    <Button onClick={() => form.reset()} disabled={!form.isDirty || form.processing}>{t('admin.settings.undo')}</Button>
                    <Button type="submit" variant="primary" loading={form.processing} disabled={!form.isDirty}>{t('core.common.save')}</Button>
                </FormActions>
            </form>
        </AppLayout>
    );
}
