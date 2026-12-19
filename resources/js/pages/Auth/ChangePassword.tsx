import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Card, Input } from '@/components/ui';
import SettingsLayout, { SettingsHeading } from '@/layouts/settings/SettingsLayout';
import { useT } from '@/lib/i18n';

/** Settings > Password (also the forced first sign-in change: then the settings sub-navigation is hidden). */
export default function ChangePassword({ forced }: { forced: boolean }) {
    const { t } = useT();
    const form = useForm({ current_password: '', password: '', password_confirmation: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.put('/account/password', { preserveScroll: true, onFinish: () => form.reset() });
    };

    return (
        <SettingsLayout hideNav={forced}>
            {forced ? <p className="rounded-xl bg-warning-soft px-4 py-3 text-[14px] text-warning" role="alert">{t('core.password.forced')}</p> : null}
            <Card>
                <SettingsHeading title={t('core.password.title')} description={t('access.password.desc')} />
                <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                    <Input label={t('core.password.current')} type="password" dir="ltr" autoComplete="current-password" required value={form.data.current_password} onChange={(e) => form.setData('current_password', e.target.value)} error={form.errors.current_password} />
                    <Input label={t('core.password.new')} type="password" dir="ltr" autoComplete="new-password" required hint={t('core.password.hint')} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password} />
                    <Input label={t('core.password.confirm')} type="password" dir="ltr" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                    <div>
                        <Button type="submit" variant="primary" loading={form.processing}>{t('core.password.submit')}</Button>
                    </div>
                </form>
            </Card>
        </SettingsLayout>
    );
}
