import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Avatar, Button, Card, Input, SegmentedControl } from '@/components/ui';
import { EmailInput, MobileInput } from '@/components/form';
import SettingsLayout, { SettingsHeading } from '@/layouts/settings/SettingsLayout';
import { formatDate } from '@/lib/format';
import { useT, type Locale } from '@/lib/i18n';

interface Props {
    profile: { name: string; email: string; phone: string | null; locale: Locale; last_login_at: string | null; two_factor: boolean };
}

/** Settings > Profile: name, e-mail, phone and preferred language (also switches the UI language on save). */
export default function Profile({ profile }: Props) {
    const { t, setLocale } = useT();
    const form = useForm({ name: profile.name, email: profile.email, phone: profile.phone ?? '', locale: profile.locale });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/settings/profile', { preserveScroll: true, onSuccess: () => setLocale(form.data.locale) });
    };

    return (
        <SettingsLayout>
            <Card>
                <div className="mb-5 flex items-center gap-3">
                    <Avatar name={form.data.name || profile.name} size="lg" />
                    <div className="min-w-0">
                        <SettingsHeading title={t('access.profile.title')} description={t('access.profile.desc')} />
                    </div>
                </div>
                <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                    <div className="grid gap-4 sm:grid-cols-2">
                    <Input label={t('core.common.name')} required autoComplete="name" value={form.data.name} onChange={(e) => form.setData('name', e.target.value)} error={form.errors.name} />
                    <EmailInput label={t('core.common.email')} required autoComplete="email" value={form.data.email} onChange={(v) => form.setData('email', v)} error={form.errors.email} />
                    <MobileInput label={t('core.common.phone')} value={form.data.phone} onChange={(v) => form.setData('phone', v)} error={form.errors.phone} />
                    <div>
                        <p className="mb-1.5 text-[13px] font-medium text-ink-2">{t('access.profile.language')}</p>
                        <SegmentedControl<Locale>
                            label={t('access.profile.language')}
                            value={form.data.locale}
                            onChange={(v) => form.setData('locale', v)}
                            options={[
                                { value: 'en', label: 'English' },
                                { value: 'ur', label: <span className="font-urdu">اردو</span> },
                            ]}
                        />
                        <p className="mt-1.5 text-[12px] text-ink-3">{t('access.profile.languageHint')}</p>
                    </div>
                    </div>
                    {profile.last_login_at ? (
                        <p className="text-[12.5px] text-ink-3">
                            {t('access.profile.lastLogin')}: <span className="ltr-iso">{formatDate(profile.last_login_at)}</span>
                        </p>
                    ) : null}
                    <div className="flex justify-end">
                        <Button type="submit" variant="primary" loading={form.processing} disabled={!form.isDirty}>{t('access.profile.save')}</Button>
                    </div>
                </form>
            </Card>
        </SettingsLayout>
    );
}
