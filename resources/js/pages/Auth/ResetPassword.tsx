import type { FormEvent } from 'react';
import { useForm } from '@inertiajs/react';
import { Button, Input } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useT } from '@/lib/i18n';

export default function ResetPassword({ token, email }: { token: string; email: string }) {
    const { t } = useT();
    const form = useForm({ token, email, password: '', password_confirmation: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/reset-password', { onFinish: () => form.reset('password', 'password_confirmation') });
    };

    return (
        <GuestLayout title={t('core.reset.title')}>
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Input label={t('core.login.email')} type="email" dir="ltr" required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Input label={t('core.password.new')} type="password" dir="ltr" autoComplete="new-password" required hint={t('core.password.hint')} value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password} />
                <Input label={t('core.password.confirm')} type="password" dir="ltr" autoComplete="new-password" required value={form.data.password_confirmation} onChange={(e) => form.setData('password_confirmation', e.target.value)} />
                <Button type="submit" variant="primary" size="lg" block loading={form.processing}>{t('core.reset.submit')}</Button>
            </form>
        </GuestLayout>
    );
}
