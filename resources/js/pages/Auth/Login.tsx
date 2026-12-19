import type { FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Button, Checkbox, Input } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useT } from '@/lib/i18n';

export default function Login({ can_reset_password, status }: { can_reset_password: boolean; status?: string | null }) {
    const { t } = useT();
    const form = useForm({ email: '', password: '', remember: false });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/login', { onFinish: () => form.reset('password') });
    };

    return (
        <GuestLayout
            variant="split"
            title={t('core.login.title')}
            subtitle={t('core.login.subtitle')}
            footer={can_reset_password ? <Link href="/forgot-password" className="text-accent hover:underline">{t('core.login.forgot')}</Link> : null}
        >
            {status ? <p className="mb-4 rounded-xl bg-success-soft px-3 py-2 text-[13px] text-success" role="status">{status}</p> : null}
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Input label={t('core.login.email')} type="email" autoComplete="username" dir="ltr" autoFocus required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Input label={t('core.login.password')} type="password" autoComplete="current-password" dir="ltr" required value={form.data.password} onChange={(e) => form.setData('password', e.target.value)} error={form.errors.password} />
                <Checkbox label={t('core.login.remember')} checked={form.data.remember} onChange={(e) => form.setData('remember', e.target.checked)} />
                <Button type="submit" variant="primary" size="lg" block loading={form.processing}>{t('core.login.submit')}</Button>
            </form>
        </GuestLayout>
    );
}
