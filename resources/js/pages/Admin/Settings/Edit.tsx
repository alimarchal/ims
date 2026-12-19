import type { FormEvent } from 'react';
import { router, useForm } from '@inertiajs/react';
import { Button, Card, Checkbox, Input, Select, Switch } from '@/components/ui';
import AppLayout from '@/layouts/AppLayout';
import { useT, type MessageKey } from '@/lib/i18n';

interface Values {
    'calendar.weekly_off_days': number[];
    'locale.currency': string;
    'locale.timezone': string;
    'locale.date_format': string;
    'locale.default_language': 'en' | 'ur';
    'finance.fiscal_year_start_month': number;
    'security.password_max_age_days': number;
    'security.two_factor_required': boolean;
}

interface Props {
    branch_id: string | null;
    branches: { id: string; name: string; code: string }[];
    values: Values;
    overridden: string[];
    options: { timezones: string[]; date_formats: string[] };
}

export default function SettingsEdit({ branch_id, branches, values, overridden, options }: Props) {
    const { t } = useT();
    const form = useForm({ branch_id: branch_id ?? '', values });
    const set = <K extends keyof Values>(key: K, value: Values[K]) => form.setData('values', { ...form.data.values, [key]: value });
    const mark = (key: string) => (overridden.includes(key) ? t('core.settings.overridden') : undefined);
    const v = form.data.values;

    return (
        <AppLayout title={t('core.settings.title')} subtitle={t('core.settings.subtitle')} narrow>
            <Card className="mb-4">
                <Select
                    label={t('core.settings.scope')}
                    value={branch_id ?? ''}
                    options={[{ value: '', label: t('core.settings.companyWide') }, ...branches.map((b) => ({ value: b.id, label: `${b.name} (${b.code})` }))]}
                    onChange={(e) => router.get('/admin/settings', e.target.value ? { branch_id: e.target.value } : {})}
                />
            </Card>
            <Card>
                <form
                    className="flex flex-col gap-5"
                    noValidate
                    onSubmit={(e: FormEvent) => {
                        e.preventDefault();
                        form.put('/admin/settings', { preserveScroll: true });
                    }}
                >
                    <fieldset>
                        <legend className="mb-2 text-[13px] font-medium text-ink-2">{t('core.settings.weeklyOff')}</legend>
                        <div className="grid grid-cols-2 gap-1 sm:grid-cols-4">
                            {[0, 1, 2, 3, 4, 5, 6].map((d) => (
                                <Checkbox
                                    key={d}
                                    label={t(`core.day.${d}` as MessageKey)}
                                    checked={v['calendar.weekly_off_days'].includes(d)}
                                    onChange={(e) => set('calendar.weekly_off_days', e.target.checked ? [...v['calendar.weekly_off_days'], d] : v['calendar.weekly_off_days'].filter((x) => x !== d))}
                                />
                            ))}
                        </div>
                        {mark('calendar.weekly_off_days') ? <p className="mt-1 text-[12px] text-accent">{mark('calendar.weekly_off_days')}</p> : null}
                    </fieldset>
                    <div className="grid gap-4 sm:grid-cols-2">
                        <Input label={t('core.settings.currency')} dir="ltr" maxLength={3} labelAside={mark('locale.currency')} value={v['locale.currency']} onChange={(e) => set('locale.currency', e.target.value.toUpperCase())} />
                        <Select label={t('core.settings.timezone')} labelAside={mark('locale.timezone')} value={v['locale.timezone']} options={options.timezones.map((z) => ({ value: z, label: z }))} onChange={(e) => set('locale.timezone', e.target.value)} />
                        <Select label={t('core.settings.dateFormat')} labelAside={mark('locale.date_format')} value={v['locale.date_format']} options={options.date_formats.map((f) => ({ value: f, label: f }))} onChange={(e) => set('locale.date_format', e.target.value)} />
                        <Select label={t('core.settings.language')} value={v['locale.default_language']} options={[{ value: 'en', label: 'English' }, { value: 'ur', label: 'اردو' }]} onChange={(e) => set('locale.default_language', e.target.value as 'en' | 'ur')} />
                        <Input label={t('core.settings.fiscal')} type="number" min={1} max={12} value={v['finance.fiscal_year_start_month']} onChange={(e) => set('finance.fiscal_year_start_month', Number(e.target.value))} />
                        <Input label={t('core.settings.passwordAge')} type="number" min={0} max={365} value={v['security.password_max_age_days']} onChange={(e) => set('security.password_max_age_days', Number(e.target.value))} />
                    </div>
                    <Switch label={t('core.settings.twofa')} checked={v['security.two_factor_required']} onChange={(x) => set('security.two_factor_required', x)} />
                    {Object.keys(form.errors).length ? <p className="text-[13px] text-danger" role="alert">{Object.values(form.errors)[0]}</p> : null}
                    <Button type="submit" variant="primary" loading={form.processing}>{t('core.common.save')}</Button>
                </form>
            </Card>
        </AppLayout>
    );
}
