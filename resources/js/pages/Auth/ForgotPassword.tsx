import type { FormEvent } from 'react';
import { Link, useForm } from '@inertiajs/react';
import { Button, Input } from '@/components/ui';
import GuestLayout from '@/layouts/GuestLayout';
import { useT } from '@/lib/i18n';

export default function ForgotPassword({ status }: { status?: string | null }) {
    const { t } = useT();
    const form = useForm({ email: '' });
    const submit = (e: FormEvent) => {
        e.preventDefault();
        form.post('/forgot-password');
    };

    return (
        <GuestLayout title={t('core.forgot.title')} subtitle={t('core.forgot.subtitle')} footer={<Link href="/login" className="text-accent hover:underline">{t('core.forgot.back')}</Link>}>
            {status ? <p className="mb-4 rounded-xl bg-success-soft px-3 py-2 text-[13px] text-success" role="status">{status}</p> : null}
            <form onSubmit={submit} className="flex flex-col gap-4" noValidate>
                <Input label={t('core.login.email')} type="email" dir="ltr" autoFocus required value={form.data.email} onChange={(e) => form.setData('email', e.target.value)} error={form.errors.email} />
                <Button type="submit" variant="primary" size="lg" block loading={form.processing}>{t('core.forgot.submit')}</Button>
            </form>
        </GuestLayout>
    );
}
